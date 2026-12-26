<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Status;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Reune os indicadores e os dados estatisticos do painel de administracao.
     */
    public function index(): View
    {
        $today = Carbon::today();
        $monthStart = $today->copy()->startOfMonth();
        $thirtyDaysAgo = $today->copy()->subDays(29);
        $metricsStart = $monthStart->lessThan($thirtyDaysAgo) ? $monthStart : $thirtyDaysAgo;

        // ------------------------------------------------------------------
        // Marcações por dia (desde o mais antigo entre início do mês e há 30
        // dias), usado para o KPI do mês/hoje, a taxa de cancelamento e o
        // gráfico "marcações por dia".
        // ------------------------------------------------------------------
        $dailyAppointments = DB::table('appointments')
            ->whereBetween('date', [$metricsStart->toDateString(), $today->toDateString()])
            ->selectRaw(
                'date, COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS cancelled',
                [Status::Cancelled->value],
            )
            ->groupBy('date')
            ->get()
            ->keyBy(fn (object $row): string => Carbon::parse($row->date)->toDateString());

        $appointmentsMonth = 0;
        $appointmentsToday = 0;
        $totalLast30 = 0;
        $cancelledLast30 = 0;

        foreach ($dailyAppointments as $date => $metrics) {
            $date = Carbon::parse($date);
            $dailyTotal = (int) $metrics->total;

            if ($date->greaterThanOrEqualTo($monthStart)) {
                $appointmentsMonth += $dailyTotal;
            }

            if ($date->equalTo($today)) {
                $appointmentsToday = $dailyTotal;
            }

            if ($date->greaterThanOrEqualTo($thirtyDaysAgo)) {
                $totalLast30 += $dailyTotal;
                $cancelledLast30 += (int) $metrics->cancelled;
            }
        }

        // ------------------------------------------------------------------
        // Receita (total e do mês) e utilizadores ativos por papel.
        // ------------------------------------------------------------------
        $paymentMetrics = DB::table('payments')
            ->where('status', 'paid')
            ->selectRaw('COALESCE(SUM(amount), 0) AS revenue_total')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN paid_at >= ? THEN amount ELSE 0 END), 0) AS revenue_month',
                [$monthStart],
            )
            ->first();

        $activeUsersByRole = DB::table('users')
            ->where('active', true)
            ->whereIn('role', [UserRole::Client->value, UserRole::Barber->value])
            ->select('role')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('role')
            ->pluck('total', 'role');

        // Subscrições (F7): ativas agora e receita de subscrições paga este mês.
        $subscriptionRevenueMonth = Payment::where('status', 'paid')
            ->whereNotNull('subscription_id')
            ->where('paid_at', '>=', $monthStart)
            ->sum('amount');

        $kpis = [
            'subscriptionsActive' => DB::table('subscriptions')->where('status', SubscriptionStatus::Active->value)->count(),
            'subscriptionRevenueMonth' => (float) $subscriptionRevenueMonth,
            'revenueMonth' => (float) $paymentMetrics->revenue_month,
            'revenueTotal' => (float) $paymentMetrics->revenue_total,
            'appointmentsMonth' => $appointmentsMonth,
            'appointmentsToday' => $appointmentsToday,
            'clients' => (int) ($activeUsersByRole[UserRole::Client->value] ?? 0),
            'barbers' => (int) ($activeUsersByRole[UserRole::Barber->value] ?? 0),
            'cancelRate' => $totalLast30 > 0 ? round(($cancelledLast30 / $totalLast30) * 100) : 0,
        ];

        // ------------------------------------------------------------------
        // Gráfico "marcações por dia" (últimos 30 dias).
        // ------------------------------------------------------------------
        $days = [];
        $perDay = [];

        for ($i = 29; $i >= 0; $i--) {
            $currentDay = $today->copy()->subDays($i);
            $dateKey = $currentDay->toDateString();
            $days[] = $currentDay->format('d/m');
            $perDay[] = (int) ($dailyAppointments[$dateKey]->total ?? 0);
        }

        // ------------------------------------------------------------------
        // Gráfico "receita por mês" (últimos 6 meses).
        // ------------------------------------------------------------------
        $sixMonthsAgo = $today->copy()->startOfMonth()->subMonths(5);
        $revenueByMonth = DB::table('payments')
            ->where('status', 'paid')
            ->where('paid_at', '>=', $sixMonthsAgo)
            ->selectRaw("DATE_TRUNC('month', paid_at) AS month, SUM(amount) AS total")
            ->groupByRaw("DATE_TRUNC('month', paid_at)")
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                Carbon::parse($row->month)->format('Y-m') => (float) $row->total,
            ]);

        $months = [];
        $revenue = [];

        for ($i = 0; $i < 6; $i++) {
            $currentMonth = $sixMonthsAgo->copy()->addMonths($i);
            $months[] = $currentMonth->format('m/Y');
            $revenue[] = round($revenueByMonth[$currentMonth->format('Y-m')] ?? 0, 2);
        }

        // ------------------------------------------------------------------
        // Top barbeiros, top serviços e marcações por estado (os três
        // gráficos restantes), e a lista "próximas marcações" do painel.
        // ------------------------------------------------------------------
        $barbers = User::where('role', UserRole::Barber->value)
            ->withCount([
                'appointmentsAsBarber as total' => fn ($query) => $query->where('status', '!=', Status::Cancelled->value),
            ])
            ->orderByDesc('total')
            ->get();

        $topServices = Service::withCount([
            'appointments as total' => fn ($query) => $query->where('status', '!=', Status::Cancelled->value),
        ])
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $byStatus = Appointment::query()
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statusLabels = [
            Status::Pending->value => 'Pendentes',
            Status::Confirmed->value => 'Confirmadas',
            Status::Completed->value => 'Concluídas',
            Status::Cancelled->value => 'Canceladas',
        ];

        $charts = [
            'perDay' => ['labels' => $days, 'data' => $perDay],
            'revenue' => ['labels' => $months, 'data' => $revenue],
            'barbers' => [
                'labels' => $barbers->pluck('name')->all(),
                'data' => $barbers->pluck('total')->all(),
            ],
            'services' => [
                'labels' => $topServices->pluck('name')->all(),
                'data' => $topServices->pluck('total')->all(),
            ],
            'status' => [
                'labels' => array_values($statusLabels),
                'data' => array_map(fn (string $status): int => (int) ($byStatus[$status] ?? 0), array_keys($statusLabels)),
            ],
        ];

        $upcoming = Appointment::with(['customer', 'barber', 'service'])
            ->where('date', '>=', $today->toDateString())
            ->whereIn('status', [Status::Pending->value, Status::Confirmed->value])
            ->orderBy('date')
            ->orderBy('time')
            ->limit(6)
            ->get();

        return view('admin.dashboard', compact('kpis', 'charts', 'upcoming'));
    }
}