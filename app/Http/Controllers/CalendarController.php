<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Services\GoogleCalendarService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Agenda mensal de um barbeiro (grelha de semanas com as marcações e,
 * se ligado, os eventos ocupados do Google Calendar).
 */
class CalendarController extends Controller
{
    // A minha agenda (o barbeiro autenticado).
    public function mine(Request $request)
    {
        return view('calendar.show', $this->buildCalendarData(
            $request->user(),
            $request->query('month'),
            app(GoogleCalendarService::class)
        ));
    }

    // Agenda de outro barbeiro, só para consulta (ex.: admin a ver um barbeiro).
    public function show(Request $request, User $barber)
    {
        abort_unless($barber->role === UserRole::Barber, 404);

        $this->authorize('viewBarberCalendar', $barber);

        return view('calendar.show', $this->buildCalendarData(
            $barber,
            $request->query('month'),
            app(GoogleCalendarService::class),
            readOnly: true
        ));
    }

    // Lista de barbeiros, para o admin escolher de quem quer ver a agenda.
    public function barbers()
    {
        $barbers = User::where('role', UserRole::Barber)->orderBy('name')->get();

        return view('calendar.index', compact('barbers'));
    }

    // Formulário de marcação walk-in (cliente sem conta, registado na hora).
    public function create(Request $request)
    {
        $this->authorize('createWalkIn', Appointment::class);

        $barber = $request->user();

        $clients = User::where('role', UserRole::Client)->orderBy('name')->get();
        $services = $barber->services()->orderBy('name')->get();

        return view('calendar.create', compact('barber', 'clients', 'services'));
    }

    // Grava a marcação walk-in criada pelo barbeiro a partir da própria agenda.
    public function store(Request $request)
    {
        $this->authorize('createWalkIn', Appointment::class);

        $barber = $request->user();
        $allowedServiceIds = $barber->services()->pluck('services.id')->toArray();

        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'service_id' => ['required', 'integer', Rule::in($allowedServiceIds)],
            'client_type' => ['required', Rule::in(['existing', 'walk_in'])],
            'customer_id' => [
                'required_if:client_type,existing',
                'nullable',
                Rule::exists('users', 'id')->where('role', UserRole::Client->value),
            ],
            'walk_in_name' => ['required_if:client_type,walk_in', 'nullable', 'string', 'max:255'],
            'walk_in_phone' => ['nullable', 'string', 'max:30'],
        ], [
            'service_id.in' => 'Este barbeiro não realiza o serviço selecionado.',
        ]);

        $service = Service::findOrFail($data['service_id']);

        if (! $barber->isAvailableFor($service, $data['date'], $data['time'])) {
            throw ValidationException::withMessages([
                'time' => 'Já tens outra marcação, bloqueio ou indisponibilidade nesse horário.',
            ]);
        }

        $isExisting = $data['client_type'] === 'existing';

        Appointment::create([
            'date' => $data['date'],
            'time' => $data['time'],
            'service_id' => $service->id,
            'barber_id' => $barber->id,
            'customer_id' => $isExisting ? $data['customer_id'] : null,
            'walk_in_name' => $isExisting ? null : $data['walk_in_name'],
            'walk_in_phone' => $isExisting ? null : ($data['walk_in_phone'] ?? null),
        ]);

        return redirect()->route('calendar.mine')->with('success', __('Marcação adicionada à agenda.'));
    }

    /**
     * Monta a grelha de semanas de um mês (com os dias da semana anterior/
     * seguinte que entram para completar a primeira e a última semana),
     * cada dia já com as marcações e os eventos do Google Calendar desse dia.
     */
    private function buildCalendarData(
        User $barber,
        ?string $monthParam,
        GoogleCalendarService $calendar,
        bool $readOnly = false
    ): array {
        $month = ($monthParam && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam))
            ? Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth()
            : now()->startOfMonth();

        $gridStart = $month->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::MONDAY);

        $appointments = Appointment::with(['customer', 'service'])
            ->where('barber_id', $barber->id)
            ->whereBetween('date', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->orderBy('time')
            ->get()
            ->groupBy(fn (Appointment $appointment) => $appointment->date->format('Y-m-d'));

        $googleEvents = collect($calendar->busyEventsForCalendar(
            $barber,
            $gridStart->copy()->startOfDay(),
            $gridEnd->copy()->endOfDay()
        ));

        $weeks = [];
        $cursor = $gridStart->copy();

        while ($cursor <= $gridEnd) {
            $week = [];

            for ($i = 0; $i < 7; $i++) {
                $day = $cursor->format('Y-m-d');

                $week[] = [
                    'date' => $cursor->copy(),
                    'inMonth' => $cursor->month === $month->month,
                    'isToday' => $cursor->isToday(),
                    'appointments' => $appointments->get($day, collect()),
                    'googleEvents' => $googleEvents->get($day, []),
                ];

                $cursor->addDay();
            }

            $weeks[] = $week;
        }

        return [
            'barber' => $barber,
            'month' => $month,
            'weeks' => $weeks,
            'prevMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
            'readOnly' => $readOnly,
        ];
    }
}
