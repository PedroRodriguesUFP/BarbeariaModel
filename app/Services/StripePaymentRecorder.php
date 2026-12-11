<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Grava no nosso sistema um pagamento feito na Stripe.
 *
 * Tanto o regresso do cliente (PaymentController::success /
 * SubscriptionController::success) como o webhook da Stripe passam por
 * aqui. Cada sessão da Stripe só gera um pagamento, não importa quantas
 * vezes ou por que ordem chegue (a coluna stripe_session_id é única).
 *
 * Há dois tipos de sessão:
 *  - marcação: client_reference_id = id da marcação;
 *  - subscrição (F4): metadata.subscription_id = id da subscrição.
 */
class StripePaymentRecorder
{
    /**
     * @param  object  $session  Sessão da Stripe (id, payment_status, client_reference_id, amount_total, metadata).
     * @return Payment|null null se a sessão ainda não está paga ou a marcação/subscrição não existe.
     */
    public function record(object $session): ?Payment
    {
        if ($session->payment_status !== 'paid') {
            return null;
        }

        $subscriptionId = self::subscriptionIdOf($session);

        if ($subscriptionId !== null) {
            return $this->recordSubscription($session, $subscriptionId);
        }

        // Só ids numéricos: evita um erro de tipo na BD com referências que não são de marcações.
        if (! ctype_digit((string) ($session->client_reference_id ?? ''))) {
            return null;
        }

        $appointment = Appointment::find($session->client_reference_id);

        // Sem cliente com conta (walk-in) não há payer_id para gravar.
        if ($appointment === null || $appointment->customer_id === null) {
            return null;
        }

        // Se esta sessão já foi gravada, devolve o pagamento que já existe.
        return Payment::createOrFirst(
            ['stripe_session_id' => $session->id],
            [
                'appointment_id' => $appointment->id,
                'payer_id'       => $appointment->customer_id,
                // Valor realmente cobrado pela Stripe (vem em cêntimos).
                'amount'         => $session->amount_total / 100,
                'method'         => PaymentMethod::Card->value,
                'status'         => PaymentStatus::Paid->value,
                'paid_at'        => now(),
            ]
        );
    }

    // id da subscrição guardado em metadata.subscription_id, ou null.
    public static function subscriptionIdOf(object $session): ?int
    {
        $metadata = $session->metadata ?? null;
        $id = is_array($metadata) ? ($metadata['subscription_id'] ?? null) : ($metadata->subscription_id ?? null);

        return $id !== null && ctype_digit((string) $id) ? (int) $id : null;
    }

    /**
     * Pagamento de subscrição (RN-S08): numa só transação grava o pagamento
     * (appointment_id nulo) e passa a subscrição de pending_payment a active.
     * Idempotente: o mesmo evento duas vezes devolve o mesmo pagamento.
     */
    private function recordSubscription(object $session, int $subscriptionId): ?Payment
    {
        return DB::transaction(function () use ($session, $subscriptionId) {
            $subscription = Subscription::with('plan')->lockForUpdate()->find($subscriptionId);

            if ($subscription === null) {
                return null;
            }

            $existing = Payment::where('stripe_session_id', $session->id)->first();
            if ($existing !== null) {
                return $existing;
            }

            $payment = Payment::create([
                'subscription_id'   => $subscription->id,
                // Dívida técnica: payer_id ainda existe no Laravel (ver 07-subscricoes.md).
                'payer_id'          => $subscription->user_id,
                'amount'            => $session->amount_total / 100,
                'method'            => PaymentMethod::Card->value,
                'status'            => PaymentStatus::Paid->value,
                'paid_at'           => now(),
                'stripe_session_id' => $session->id,
            ]);

            if ($subscription->status === SubscriptionStatus::PendingPayment) {
                // O período conta a partir do dia em que é paga.
                $start = CarbonImmutable::today();

                $subscription->forceFill([
                    'status'     => SubscriptionStatus::Active->value,
                    'start_date' => $start->toDateString(),
                    'end_date'   => $subscription->plan->endDateFor($start)->toDateString(),
                ])->save();
            }

            return $payment;
        });
    }
}
