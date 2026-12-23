<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\StripeGateway;
use App\Services\StripePaymentRecorder;
use App\Services\SubscriptionBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Stripe\Exception\ApiConnectionException;

/**
 * Subscrição do cliente (F4 e F6): ver planos, comprar via Stripe e ver o saldo.
 *
 * Compra (D5): cada período é pago uma vez (Stripe Checkout, mode=payment).
 *  1. store: cria a subscrição em pending_payment e manda para a Stripe;
 *  2. o webhook (ou o regresso em success) grava o pagamento e ativa-a.
 */
class SubscriptionController extends Controller
{
    public function plans(Request $request)
    {
        $plans = SubscriptionPlan::where('active', true)
            ->orderBy('billing_period')
            ->orderBy('monthly_price')
            ->get();

        $live = $request->user()->liveSubscription()?->load('plan');

        // Poupança do anual face a 12 mensalidades do plano mensal mais barato.
        $monthly = $plans->firstWhere(fn ($p) => ! $p->isYearly());
        $savings = [];
        foreach ($plans as $plan) {
            if ($plan->isYearly() && $monthly) {
                $diff = round((float) $monthly->monthly_price * 12 - (float) $plan->monthly_price, 2);
                $savings[$plan->id] = $diff > 0 ? $diff : null;
            }
        }

        return view('subscriptions.plans', compact('plans', 'live', 'savings'));
    }

    public function show(Request $request, SubscriptionBookingService $bookings)
    {
        $subscription = $request->user()->liveSubscription()
            ?? $request->user()->subscriptions()->latest('start_date')->first();

        if ($subscription === null) {
            return redirect()->route('subscriptions.plans');
        }

        $this->authorize('view', $subscription);

        $subscription->load('plan');
        $months = $subscription->isActive() ? $bookings->remainingByMonth($subscription) : [];

        $appointments = $subscription->appointments()
            ->with(['barber', 'service'])
            ->orderBy('date')
            ->orderBy('time')
            ->get();

        return view('subscriptions.show', compact('subscription', 'months', 'appointments'));
    }

    public function store(Request $request, StripeGateway $stripe)
    {
        $this->authorize('create', Subscription::class);

        $data = $request->validate([
            'plan_id' => ['required', Rule::exists('subscription_plans', 'id')->where('active', true)],
        ], [
            'plan_id.required' => 'Escolha um plano.',
            'plan_id.exists' => 'O plano escolhido não está disponível.',
        ]);

        $user = $request->user();
        $plan = SubscriptionPlan::findOrFail($data['plan_id']);

        $subscription = DB::transaction(function () use ($user, $plan) {
            $live = $user->subscriptions()->live()->lockForUpdate()->first();

            // RN-S07: só uma subscrição viva. Uma compra pendente pode ser retomada
            // (por exemplo, o cliente fechou a página da Stripe ou mudou de plano).
            if ($live !== null && $live->status !== SubscriptionStatus::PendingPayment) {
                return null;
            }

            $start = CarbonImmutable::today();
            $subscription = $live ?? new Subscription(['user_id' => $user->id]);

            $subscription->forceFill([
                'subscription_plan_id' => $plan->id,
                'start_date' => $start->toDateString(),
                'end_date' => $plan->endDateFor($start)->toDateString(),
                'status' => SubscriptionStatus::PendingPayment->value,
            ])->save();

            return $subscription;
        });

        if ($subscription === null) {
            return redirect()
                ->route('subscriptions.show')
                ->with('error', __('Já tem uma subscrição. Só pode ter uma de cada vez.'));
        }

        $subscription->load(['plan', 'user']);

        try {
            $session = $stripe->createSubscriptionCheckout(
                $subscription,
                route('subscriptions.success').'?session_id={CHECKOUT_SESSION_ID}',
                route('subscriptions.cancel')
            );

            return redirect()->away($session->url);
        } catch (ApiConnectionException $e) {
            Log::warning('Stripe sem resposta (subscrição): '.$e->getMessage());

            return back()->with('error', __('O serviço de pagamento demorou demasiado a responder. Tente novamente daqui a pouco.'));
        } catch (\Exception $e) {
            Log::error('Erro Stripe (subscrição): '.$e->getMessage());

            return back()->with('error', __('Serviço de pagamento indisponível.'));
        }
    }

    /**
     * Regresso da Stripe. Confirma na Stripe que a sessão foi paga e é de
     * uma subscrição deste cliente; o webhook faz o mesmo registo (idempotente).
     */
    public function success(Request $request, StripeGateway $stripe, StripePaymentRecorder $recorder)
    {
        $data = $request->validate(['session_id' => ['nullable', 'string', 'max:255']]);

        if (empty($data['session_id'])) {
            return $this->notConfirmed();
        }

        try {
            $session = $stripe->retrieveSession($data['session_id']);
        } catch (\Exception $e) {
            Log::warning('Stripe: não foi possível confirmar a subscrição: '.$e->getMessage());

            return $this->notConfirmed();
        }

        $subscriptionId = StripePaymentRecorder::subscriptionIdOf($session);
        $subscription = $subscriptionId ? Subscription::find($subscriptionId) : null;

        if ($subscription === null || (int) $subscription->user_id !== (int) $request->user()->id) {
            return $this->notConfirmed();
        }

        if ($recorder->record($session) === null) {
            return $this->notConfirmed();
        }

        return redirect()
            ->route('subscriptions.show')
            ->with('success', __('Subscrição ativa. Já pode marcar.'));
    }

    // O cliente desistiu na Stripe: a subscrição fica pendente e pode retomar a compra.
    public function cancel()
    {
        return redirect()
            ->route('subscriptions.plans')
            ->with('error', __('O pagamento foi cancelado. Pode tentar de novo quando quiser.'));
    }

    private function notConfirmed()
    {
        return redirect()
            ->route('subscriptions.plans')
            ->with('error', __('Ainda não foi possível confirmar o pagamento. Se pagou, a subscrição fica ativa dentro de momentos.'));
    }
}
