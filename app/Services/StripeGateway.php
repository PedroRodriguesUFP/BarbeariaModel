<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Subscription;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\HttpClient\CurlClient;
use Stripe\Stripe;
use Stripe\Webhook;

/**
 * Único sítio que fala diretamente com a biblioteca da Stripe.
 *
 * Os controllers usam esta classe em vez de chamar a Stripe à mão.
 * Assim, nos testes, basta trocar esta classe por uma falsa e nenhum
 * teste faz pedidos reais à Stripe.
 */
class StripeGateway
{
    /**
     * Cria a sessão de pagamento (a página da Stripe onde o cliente paga).
     * O preço vem sempre do serviço da marcação.
     */
    public function createCheckoutSession(
        Appointment $appointment,
        string $successUrl,
        string $cancelUrl
    ): Session {
        $this->configureApiKey();

        $service = $appointment->service;

        return Session::create([
            'client_reference_id'  => $appointment->id,
            'mode'                 => 'payment',

            'line_items' => [[
                'price_data' => [
                    'currency'     => 'eur',
                    'product_data' => [
                        'name' => 'Marcação #' . $appointment->id . ' - ' . $service->name,
                    ],
                    // A Stripe quer o valor em cêntimos.
                    'unit_amount'  => (int) round($service->price * 100),
                ],
                'quantity' => 1,
            ]],

            'success_url' => $successUrl,
            'cancel_url'  => $cancelUrl,
        ]);
    }

    /**
     * Sessão de pagamento da compra de uma subscrição (F4, D5).
     * Pagamento único (mode=payment) com o preço do plano; a subscrição é
     * identificada por metadata.subscription_id.
     * A sessão expira em 23 h, antes de o comando subscriptions:expire
     * limpar as subscrições pending_payment com mais de 24 h.
     */
    public function createSubscriptionCheckout(
        Subscription $subscription,
        string $successUrl,
        string $cancelUrl
    ): Session {
        $this->configureApiKey();

        $plan = $subscription->plan;

        return Session::create([
            'client_reference_id' => 'subscription-' . $subscription->id,
            'mode'                => 'payment',
            'customer_email'      => $subscription->user?->email,
            'metadata'            => ['subscription_id' => (string) $subscription->id],
            'expires_at'          => now()->addHours(23)->getTimestamp(),

            'line_items' => [[
                'price_data' => [
                    'currency'     => 'eur',
                    'product_data' => [
                        'name' => 'Subscrição ' . $plan->name . ' (' . $plan->billing_period->label() . ')',
                    ],
                    'unit_amount'  => (int) round((float) $plan->monthly_price * 100),
                ],
                'quantity' => 1,
            ]],

            'success_url' => $successUrl,
            'cancel_url'  => $cancelUrl,
        ]);
    }

    // Vai buscar uma sessão à Stripe, para confirmar se foi mesmo paga.
    public function retrieveSession(string $sessionId): Session
    {
        $this->configureApiKey();

        return Session::retrieve($sessionId);
    }

    /**
     * Valida a assinatura de um webhook e devolve o evento.
     * Lança uma exceção se a assinatura for falsa ou o corpo estiver alterado.
     */
    public function constructWebhookEvent(string $payload, ?string $signature): Event
    {
        return Webhook::constructEvent(
            $payload,
            (string) $signature,
            (string) config('services.stripe.webhook_secret')
        );
    }

    /**
     * Chave + tempos de espera + tentativas.
     * - timeout: tempo máximo à espera da resposta da Stripe.
     * - connect_timeout: tempo máximo para estabelecer a ligação.
     * - retries: a biblioteca repete sozinha em falhas de rede (com
     *   chave de idempotência, por isso não cobra duas vezes).
     */
    private function configureApiKey(): void
    {
        Stripe::setApiKey(config('services.stripe.secret'));
        Stripe::setMaxNetworkRetries((int) config('services.stripe.retries'));

        $client = CurlClient::instance();
        $client->setTimeout((int) config('services.stripe.timeout'));
        $client->setConnectTimeout((int) config('services.stripe.connect_timeout'));
    }
}
