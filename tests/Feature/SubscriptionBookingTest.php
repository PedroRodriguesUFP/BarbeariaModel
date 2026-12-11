<?php

use App\Enums\Status;
use App\Enums\SubscriptionStatus;
use App\Models\ApiToken;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Services\StripeGateway;
use App\Services\SubscriptionBookingService;

// F5/F6 — marcar com a subscrição (web e API), marcação em bloco e efeitos nas marcações.

beforeEach(function () {
    subscriptionFakeExternal();
    $this->service = Service::factory()->create(['duration_minutes' => 30]);
    $this->barber = subscriptionBarber($this->service);
});

function subscriptionPayload($test, array $extra = []): array
{
    return array_merge([
        'date' => today()->addDay()->toDateString(),
        'time' => '10:00',
        'barber_id' => $test->barber->id,
        'service_id' => $test->service->id,
        'use_subscription' => '1',
    ], $extra);
}

test('formulario de nova marcacao mostra o toggle a quem tem subscricao ativa', function () {
    $sub = Subscription::factory()->create();

    $this->actingAs($sub->user)
        ->get(route('appointments.create'))
        ->assertOk()
        ->assertSee('Usar a minha subscrição', false);

    $this->actingAs(User::factory()->client()->create())
        ->get(route('appointments.create'))
        ->assertOk()
        ->assertDontSee('Usar a minha subscrição', false);
});

test('cliente marca com a subscricao: coberta e sem pagamento', function () {
    $sub = Subscription::factory()->create();

    $this->actingAs($sub->user)
        ->post(route('appointments.store'), subscriptionPayload($this))
        ->assertRedirect(route('appointments.index'))
        ->assertSessionHas('success', 'Marcação criada. Coberta pela subscrição.');

    $a = Appointment::sole();
    expect($a->subscription_id)->toBe($sub->id)
        ->and($a->customer_id)->toBe($sub->user_id)
        ->and(Payment::count())->toBe(0);
});

test('sem use_subscription a marcacao continua avulsa', function () {
    $sub = Subscription::factory()->create();

    $this->actingAs($sub->user)
        ->post(route('appointments.store'), subscriptionPayload($this, ['use_subscription' => '0']))
        ->assertRedirect();

    expect(Appointment::sole()->subscription_id)->toBeNull();
});

test('use_subscription sem subscricao ativa da erro de validacao', function () {
    Subscription::factory()->suspensa()->create();
    $client = User::factory()->client()->create();

    $this->actingAs($client)
        ->post(route('appointments.store'), subscriptionPayload($this))
        ->assertSessionHasErrors('use_subscription');

    expect(Appointment::count())->toBe(0);
});

test('a 3.a marcacao do mes e recusada com mensagem, sem HTTP 500', function () {
    $sub = Subscription::factory()->create();
    $this->actingAs($sub->user);

    $this->post(route('appointments.store'), subscriptionPayload($this, ['time' => '10:00']));
    $this->post(route('appointments.store'), subscriptionPayload($this, ['time' => '11:00']));

    $this->post(route('appointments.store'), subscriptionPayload($this, ['time' => '12:00']))
        ->assertSessionHasErrors(['date' => 'Já usou as 2 marcações de '.SubscriptionBookingService::monthLabel(today()->addDay()).' incluídas na subscrição.']);

    expect(Appointment::count())->toBe(2);
});

test('marcacao coberta nao se paga', function () {
    $sub = Subscription::factory()->create();
    $this->actingAs($sub->user)->post(route('appointments.store'), subscriptionPayload($this));
    $a = Appointment::sole();

    $this->mock(StripeGateway::class)->shouldNotReceive('createCheckoutSession');

    $this->actingAs($sub->user)
        ->post(route('payments.checkout', $a))
        ->assertSessionHas('error', 'Esta marcação está coberta pela subscrição.');
});

test('editar marcacao coberta para um mes com janela fechada da erro, nao 500', function () {
    $sub = annualSubscription();
    $this->actingAs($sub->user)->post(route('appointments.store'), subscriptionPayload($this));
    $a = Appointment::sole();

    $longe = today()->startOfMonth()->addMonths(2)->addDays(9)->toDateString();

    $this->actingAs($sub->user)
        ->put(route('appointments.update', $a), [
            'date' => $longe,
            'time' => '10:00',
            'barber_id' => $this->barber->id,
            'service_id' => $this->service->id,
        ])
        ->assertSessionHasErrors(['date' => 'A janela de marcação para esse mês ainda não abriu.']);

    expect($a->fresh()->date->toDateString())->toBe(today()->addDay()->toDateString());
});

test('barbeiro confirma e conclui marcacao coberta mesmo depois de a subscricao ser suspensa', function () {
    $sub = Subscription::factory()->create();
    $this->actingAs($sub->user)->post(route('appointments.store'), subscriptionPayload($this));
    $a = Appointment::sole();

    $sub->forceFill(['status' => SubscriptionStatus::Suspended->value])->save();

    $this->actingAs($this->barber)->patch(route('appointments.confirm', $a))->assertRedirect();
    expect($a->fresh()->status)->toBe(Status::Confirmed);

    $this->actingAs($this->barber)->patch(route('appointments.complete', $a))->assertRedirect();
    expect($a->fresh()->status)->toBe(Status::Completed);
});

test('cancelar uma marcacao coberta devolve-a ao saldo do mes', function () {
    $sub = Subscription::factory()->create();
    $this->actingAs($sub->user);
    $this->post(route('appointments.store'), subscriptionPayload($this, ['time' => '10:00']));
    $this->post(route('appointments.store'), subscriptionPayload($this, ['time' => '11:00']));

    $this->patch(route('appointments.cancel', Appointment::first()))->assertRedirect();

    $this->post(route('appointments.store'), subscriptionPayload($this, ['time' => '12:00']))
        ->assertSessionHasNoErrors();

    expect(Appointment::where('status', '!=', 'cancelled')->count())->toBe(2);
});

test('API: cliente marca com a subscricao (201)', function () {
    $sub = Subscription::factory()->create();

    $this->withToken(ApiToken::issueFor($sub->user, 't'))
        ->postJson('/api/v1/appointments', subscriptionPayload($this, ['use_subscription' => true]))
        ->assertCreated()
        ->assertJsonPath('data.subscription_id', $sub->id)
        ->assertJsonPath('data.booked_in_bulk', false);
});

test('API: quota esgotada devolve 422 com mensagem', function () {
    $sub = Subscription::factory()->create();
    $token = ApiToken::issueFor($sub->user, 't');

    foreach (['10:00', '11:00'] as $hora) {
        $this->withToken($token)->postJson('/api/v1/appointments', subscriptionPayload($this, ['time' => $hora, 'use_subscription' => true]))->assertCreated();
    }

    $this->withToken($token)
        ->postJson('/api/v1/appointments', subscriptionPayload($this, ['time' => '12:00', 'use_subscription' => true]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('date');
});

test('marcacao em bloco por HTTP cria todas e mostra a pagina', function () {
    $sub = annualSubscription();
    $m2 = today()->startOfMonth()->addMonths(2);

    $this->actingAs($sub->user)->get(route('subscriptions.bulk.create'))->assertOk()->assertSee('Marcar tudo');

    $this->actingAs($sub->user)
        ->post(route('subscriptions.bulk.store'), ['items' => [
            ['date' => $m2->copy()->addDays(4)->toDateString(), 'time' => '10:00', 'barber_id' => $this->barber->id, 'service_id' => $this->service->id],
            ['date' => $m2->copy()->addDays(5)->toDateString(), 'time' => '10:00', 'barber_id' => $this->barber->id, 'service_id' => $this->service->id],
        ]])
        ->assertRedirect(route('subscriptions.show'))
        ->assertSessionHas('success');

    expect(Appointment::where('booked_in_bulk', true)->count())->toBe(2);

    $this->actingAs($sub->user)->get(route('subscriptions.show'))->assertOk()->assertSee('bloco');
});

test('marcacao em bloco com uma linha invalida nao cria nenhuma', function () {
    $sub = annualSubscription();
    $m2 = today()->startOfMonth()->addMonths(2);

    $this->actingAs($sub->user)
        ->post(route('subscriptions.bulk.store'), ['items' => [
            ['date' => $m2->copy()->addDays(4)->toDateString(), 'time' => '10:00', 'barber_id' => $this->barber->id, 'service_id' => $this->service->id],
            ['date' => $m2->copy()->addDays(5)->toDateString(), 'time' => '23:00', 'barber_id' => $this->barber->id, 'service_id' => $this->service->id],
        ]])
        ->assertSessionHasErrors('items.1.time');

    expect(Appointment::count())->toBe(0);
});

test('barbeiro nao usa a marcacao em bloco', function () {
    $this->actingAs($this->barber)
        ->get(route('subscriptions.bulk.create'))
        ->assertForbidden();
});
