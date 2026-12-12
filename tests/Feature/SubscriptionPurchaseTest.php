<?php

use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\StripeGateway;
use App\Services\StripePaymentRecorder;
use Database\Seeders\SubscriptionPlanSeeder;
use Stripe\Checkout\Session;
use Stripe\Event;

// F4 — compra da subscrição via Stripe Checkout (pagamento único por período).

function fakeSubscriptionSession(Subscription $sub, string $id = 'cs_sub_1', string $status = 'paid'): Session
{
    return Session::constructFrom([
        'id' => $id,
        'payment_status' => $status,
        'client_reference_id' => 'subscription-'.$sub->id,
        'amount_total' => (int) round((float) $sub->plan->monthly_price * 100),
        'metadata' => ['subscription_id' => (string) $sub->id],
    ]);
}

function fakeSubscriptionEvent(string $type, Session $session): Event
{
    return Event::constructFrom([
        'id' => 'evt_sub_1',
        'type' => $type,
        'data' => ['object' => $session->toArray()],
    ]);
}

test('cliente ve os planos ativos com a poupanca do anual', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    SubscriptionPlan::factory()->inativo()->create(['name' => 'Plano Escondido']);

    $this->actingAs(User::factory()->client()->create())
        ->get(route('subscriptions.plans'))
        ->assertOk()
        ->assertSee('Plano Mensal')
        ->assertSee('Plano Anual')
        ->assertSee('Poupa 50,00 €', false)
        ->assertDontSee('Plano Escondido');
});

test('barbeiro e convidado nao acedem as subscricoes', function () {
    $this->get(route('subscriptions.plans'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->barber()->create())
        ->get(route('subscriptions.plans'))
        ->assertForbidden();
});

test('subscrever cria a subscricao pendente e abre a Stripe', function () {
    $client = User::factory()->client()->create();
    $plan = SubscriptionPlan::factory()->create();

    $this->mock(StripeGateway::class)
        ->shouldReceive('createSubscriptionCheckout')
        ->once()
        ->andReturn(Session::constructFrom(['url' => 'https://checkout.stripe.test/sub']));

    $this->actingAs($client)
        ->post(route('subscriptions.store'), ['plan_id' => $plan->id])
        ->assertRedirect('https://checkout.stripe.test/sub');

    $sub = $client->subscriptions()->sole();
    expect($sub->status)->toBe(SubscriptionStatus::PendingPayment)
        ->and($sub->end_date->toDateString())->toBe($plan->endDateFor(today())->toDateString());
});

test('voltar a subscrever retoma a compra pendente em vez de criar outra', function () {
    $client = User::factory()->client()->create();
    $mensal = SubscriptionPlan::factory()->mensal()->create();
    $anual = SubscriptionPlan::factory()->anual()->create();

    $this->mock(StripeGateway::class)
        ->shouldReceive('createSubscriptionCheckout')
        ->twice()
        ->andReturn(Session::constructFrom(['url' => 'https://checkout.stripe.test/sub']));

    $this->actingAs($client)->post(route('subscriptions.store'), ['plan_id' => $mensal->id]);
    $this->actingAs($client)->post(route('subscriptions.store'), ['plan_id' => $anual->id]);

    $sub = $client->subscriptions()->sole();
    expect($sub->subscription_plan_id)->toBe($anual->id)
        ->and($sub->status)->toBe(SubscriptionStatus::PendingPayment);
});

test('RN-S07: com subscricao ativa nao pode comprar outra', function () {
    $sub = Subscription::factory()->create();
    $plan = SubscriptionPlan::factory()->create();

    $this->mock(StripeGateway::class)->shouldNotReceive('createSubscriptionCheckout');

    $this->actingAs($sub->user)
        ->post(route('subscriptions.store'), ['plan_id' => $plan->id])
        ->assertRedirect(route('subscriptions.show'))
        ->assertSessionHas('error');

    expect(Subscription::count())->toBe(1);
});

test('plano inativo nao pode ser subscrito', function () {
    $plan = SubscriptionPlan::factory()->inativo()->create();

    $this->actingAs(User::factory()->client()->create())
        ->post(route('subscriptions.store'), ['plan_id' => $plan->id])
        ->assertSessionHasErrors('plan_id');
});

test('pagamento grava o Payment da subscricao e ativa-a, de forma idempotente', function () {
    $sub = Subscription::factory()->pendente()->create([
        'start_date' => today()->subDays(2)->toDateString(),
        'end_date' => today()->addDays(20)->toDateString(),
    ]);
    $session = fakeSubscriptionSession($sub->load('plan'));
    $recorder = app(StripePaymentRecorder::class);

    $p1 = $recorder->record($session);
    $p2 = $recorder->record($session);

    $sub->refresh();
    expect($p1->is($p2))->toBeTrue()
        ->and(Payment::count())->toBe(1)
        ->and($p1->subscription_id)->toBe($sub->id)
        ->and($p1->appointment_id)->toBeNull()
        ->and((float) $p1->amount)->toBe(25.0)
        ->and($sub->status)->toBe(SubscriptionStatus::Active)
        // O período conta a partir do dia do pagamento.
        ->and($sub->start_date->toDateString())->toBe(today()->toDateString())
        ->and($sub->end_date->toDateString())->toBe($sub->plan->endDateFor(today())->toDateString());
});

test('sessao nao paga nao ativa a subscricao', function () {
    $sub = Subscription::factory()->pendente()->create();

    expect(app(StripePaymentRecorder::class)->record(fakeSubscriptionSession($sub->load('plan'), 'cs_x', 'unpaid')))->toBeNull()
        ->and($sub->fresh()->status)->toBe(SubscriptionStatus::PendingPayment);
});

test('webhook checkout.session.completed ativa a subscricao', function () {
    $sub = Subscription::factory()->pendente()->create();

    $this->mock(StripeGateway::class)
        ->shouldReceive('constructWebhookEvent')
        ->andReturn(fakeSubscriptionEvent('checkout.session.completed', fakeSubscriptionSession($sub->load('plan'))));

    $this->postJson('/api/stripe/webhook', [])->assertOk();

    expect($sub->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and(Payment::where('subscription_id', $sub->id)->count())->toBe(1);
});

test('webhook checkout.session.expired apaga a compra pendente sem pagamentos', function () {
    $sub = Subscription::factory()->pendente()->create();

    $this->mock(StripeGateway::class)
        ->shouldReceive('constructWebhookEvent')
        ->andReturn(fakeSubscriptionEvent('checkout.session.expired', fakeSubscriptionSession($sub->load('plan'), 'cs_exp', 'unpaid')));

    $this->postJson('/api/stripe/webhook', [])->assertOk();

    expect(Subscription::find($sub->id))->toBeNull();
});

test('regresso da Stripe ativa a subscricao do proprio cliente', function () {
    $sub = Subscription::factory()->pendente()->create();
    $session = fakeSubscriptionSession($sub->load('plan'));

    $this->mock(StripeGateway::class)
        ->shouldReceive('retrieveSession')
        ->with('cs_sub_1')
        ->andReturn($session);

    $this->actingAs($sub->user)
        ->get(route('subscriptions.success', ['session_id' => 'cs_sub_1']))
        ->assertRedirect(route('subscriptions.show'))
        ->assertSessionHas('success');

    expect($sub->fresh()->status)->toBe(SubscriptionStatus::Active);
});

test('regresso da Stripe com a sessao de outro cliente nao grava nada', function () {
    $sub = Subscription::factory()->pendente()->create();

    $this->mock(StripeGateway::class)
        ->shouldReceive('retrieveSession')
        ->andReturn(fakeSubscriptionSession($sub->load('plan')));

    $this->actingAs(User::factory()->client()->create())
        ->get(route('subscriptions.success', ['session_id' => 'cs_sub_1']))
        ->assertRedirect(route('subscriptions.plans'));

    expect(Payment::count())->toBe(0)
        ->and($sub->fresh()->status)->toBe(SubscriptionStatus::PendingPayment);
});

test('pagina da subscricao mostra o saldo por mes', function () {
    $sub = Subscription::factory()->create();

    $this->actingAs($sub->user)
        ->get(route('subscriptions.show'))
        ->assertOk()
        ->assertSee('Saldo por mês', false)
        ->assertSee('Ativa');
});

test('sem subscricao, a pagina da subscricao manda para os planos', function () {
    $this->actingAs(User::factory()->client()->create())
        ->get(route('subscriptions.show'))
        ->assertRedirect(route('subscriptions.plans'));
});
