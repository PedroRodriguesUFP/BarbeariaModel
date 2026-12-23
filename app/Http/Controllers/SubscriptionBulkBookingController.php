<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Service;
use App\Models\User;
use App\Services\SubscriptionBookingService;
use Illuminate\Http\Request;

/**
 * Marcação em bloco (D2, F5/F6): marcar de uma só vez as marcações do
 * período. Todas ou nenhuma; as regras estão no SubscriptionBookingService.
 */
class SubscriptionBulkBookingController extends Controller
{
    public function create(Request $request, SubscriptionBookingService $bookings)
    {
        $subscription = $request->user()->activeSubscription();

        if ($subscription === null) {
            return redirect()
                ->route('subscriptions.plans')
                ->with('error', __('Precisa de uma subscrição ativa para marcar em bloco.'));
        }

        $this->authorize('book', $subscription);
        $subscription->load('plan');

        $months = $bookings->remainingByMonth($subscription);

        $barbers = User::where('role', UserRole::Barber->value)
            ->where('active', true)
            ->with('services')
            ->orderBy('name')
            ->get();

        $services = Service::orderBy('name')->get();

        return view('subscriptions.bulk', compact('subscription', 'months', 'barbers', 'services'));
    }

    public function store(Request $request, SubscriptionBookingService $bookings)
    {
        $subscription = $request->user()->activeSubscription();

        if ($subscription === null) {
            return redirect()
                ->route('subscriptions.plans')
                ->with('error', __('Precisa de uma subscrição ativa para marcar em bloco.'));
        }

        $this->authorize('book', $subscription);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.date' => ['required', 'date'],
            'items.*.time' => ['required', 'date_format:H:i'],
            'items.*.barber_id' => ['required', 'integer'],
            'items.*.service_id' => ['required', 'integer'],
        ], [
            'items.required' => 'Escolha pelo menos uma marcação.',
            'items.*.date.required' => 'Indique a data em todas as linhas.',
            'items.*.date.date' => 'Há uma data inválida.',
            'items.*.time.required' => 'Indique a hora em todas as linhas.',
            'items.*.time.date_format' => 'A hora tem de estar no formato HH:MM.',
            'items.*.barber_id.required' => 'Escolha o barbeiro em todas as linhas.',
            'items.*.service_id.required' => 'Escolha o serviço em todas as linhas.',
        ]);

        $created = $bookings->bookBulk($subscription, $data['items']);

        return redirect()
            ->route('subscriptions.show')
            ->with('success', __(':count marcações criadas. Cobertas pela subscrição.', ['count' => $created->count()]));
    }
}
