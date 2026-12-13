<?php

use App\Enums\Status;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

// Regra: uma marcação só se conclui depois de paga (ou se estiver coberta por subscrição).

beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
    Http::fake(['nagerholidays.com/api/v4/Holidays/*' => Http::response([], 200)]);
});

function confirmedAppointment(?User $client = null, ?User $barber = null, array $extra = []): Appointment
{
    $client ??= User::factory()->client()->create();
    $barber ??= User::factory()->barber()->create();
    $service = Service::factory()->create(['price' => 20]);

    return Appointment::create(array_merge([
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00',
        'status' => Status::Confirmed,
        'customer_id' => $client->id,
        'service_id' => $service->id,
        'barber_id' => $barber->id,
    ], $extra));
}

function payAppointment(Appointment $appointment, string $status = 'paid'): Payment
{
    return Payment::create([
        'appointment_id' => $appointment->id,
        'payer_id' => $appointment->customer_id ?? $appointment->barber_id,
        'amount' => 20,
        'method' => 'card',
        'status' => $status,
        'paid_at' => $status === 'paid' ? now() : null,
    ]);
}

test('o barbeiro não consegue concluir uma marcação confirmada por pagar', function () {
    $barber = User::factory()->barber()->create();
    $appointment = confirmedAppointment(barber: $barber);

    $this->actingAs($barber)
        ->patch(route('appointments.complete', $appointment))
        ->assertSessionHasErrors('status');

    expect($appointment->fresh()->status)->toBe(Status::Confirmed);
});

test('um pagamento pendente ou falhado não deixa concluir', function () {
    $barber = User::factory()->barber()->create();
    $appointment = confirmedAppointment(barber: $barber);
    payAppointment($appointment, 'pending');
    payAppointment($appointment, 'failed');

    $this->actingAs($barber)
        ->patch(route('appointments.complete', $appointment))
        ->assertSessionHasErrors('status');

    expect($appointment->fresh()->status)->toBe(Status::Confirmed);
});

test('depois de paga, o barbeiro conclui a marcação', function () {
    $barber = User::factory()->barber()->create();
    $appointment = confirmedAppointment(barber: $barber);
    payAppointment($appointment);

    $this->actingAs($barber)
        ->patch(route('appointments.complete', $appointment))
        ->assertSessionHasNoErrors();

    expect($appointment->fresh()->status)->toBe(Status::Completed);
});

test('o admin também não consegue concluir uma marcação por pagar', function () {
    $appointment = confirmedAppointment();

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('appointments.complete', $appointment))
        ->assertSessionHasErrors('status');

    expect($appointment->fresh()->status)->toBe(Status::Confirmed);
});

test('mesmo fora do controlador, o model recusa concluir uma marcação por pagar', function () {
    $appointment = confirmedAppointment();

    expect(fn () => $appointment->update(['status' => Status::Completed]))
        ->toThrow(DomainException::class);

    expect($appointment->fresh()->status)->toBe(Status::Confirmed);
});

test('marcação coberta por subscrição não exige pagamento para ser concluída', function () {
    // Em memória: o fluxo completo com subscrição está em SubscriptionBookingTest.
    $appointment = new Appointment(['status' => Status::Confirmed]);
    $appointment->forceFill(['subscription_id' => 1]);
    $appointment->setRelation('payments', collect());

    expect($appointment->requiresPayment())->toBeFalse()
        ->and($appointment->isAwaitingPayment())->toBeFalse()
        ->and($appointment->canBeCompleted())->toBeTrue();
});

test('o barbeiro regista o pagamento no local e depois já pode concluir', function () {
    $barber = User::factory()->barber()->create();
    $appointment = confirmedAppointment(barber: $barber);

    $this->actingAs($barber)
        ->post(route('appointments.on-site-payment', $appointment), ['method' => 'cash'])
        ->assertSessionHasNoErrors();

    $payment = Payment::where('appointment_id', $appointment->id)->sole();
    expect($payment->status)->toBe('paid')
        ->and($payment->method)->toBe('cash')
        ->and((float) $payment->amount)->toBe(20.0);

    $this->actingAs($barber)
        ->patch(route('appointments.complete', $appointment))
        ->assertSessionHasNoErrors();

    expect($appointment->fresh()->status)->toBe(Status::Completed);
});

test('cliente sem conta (walk-in): o barbeiro regista o pagamento e conclui', function () {
    $barber = User::factory()->barber()->create();
    $appointment = confirmedAppointment(barber: $barber, extra: [
        'customer_id' => null,
        'walk_in_name' => 'Cliente de balcão',
        'walk_in_phone' => '912345678',
    ]);

    $this->actingAs($barber)
        ->post(route('appointments.on-site-payment', $appointment), ['method' => 'mbway'])
        ->assertSessionHasNoErrors();

    expect(Payment::where('appointment_id', $appointment->id)->sole()->payer_id)->toBe($barber->id);

    $this->actingAs($barber)->patch(route('appointments.complete', $appointment))->assertSessionHasNoErrors();
    expect($appointment->fresh()->status)->toBe(Status::Completed);
});

test('dois registos seguidos não criam dois pagamentos', function () {
    $barber = User::factory()->barber()->create();
    $appointment = confirmedAppointment(barber: $barber);

    $this->actingAs($barber)->post(route('appointments.on-site-payment', $appointment), ['method' => 'cash']);
    $this->actingAs($barber)
        ->post(route('appointments.on-site-payment', $appointment), ['method' => 'cash'])
        ->assertSessionHasErrors('status');

    expect(Payment::where('appointment_id', $appointment->id)->count())->toBe(1);
});

test('o pagamento no local não aceita cartão nem métodos inventados', function () {
    $barber = User::factory()->barber()->create();
    $appointment = confirmedAppointment(barber: $barber);

    $this->actingAs($barber)
        ->post(route('appointments.on-site-payment', $appointment), ['method' => 'card'])
        ->assertSessionHasErrors('method');
    $this->actingAs($barber)
        ->post(route('appointments.on-site-payment', $appointment), ['method' => 'bitcoin'])
        ->assertSessionHasErrors('method');

    expect(Payment::count())->toBe(0);
});

test('só o barbeiro da marcação (ou o admin) regista pagamento no local', function () {
    $appointment = confirmedAppointment();

    $this->actingAs($appointment->customer)
        ->post(route('appointments.on-site-payment', $appointment), ['method' => 'cash'])
        ->assertForbidden();

    $this->actingAs(User::factory()->barber()->create())
        ->post(route('appointments.on-site-payment', $appointment), ['method' => 'cash'])
        ->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('appointments.on-site-payment', $appointment), ['method' => 'cash'])
        ->assertSessionHasNoErrors();

    expect(Payment::where('appointment_id', $appointment->id)->count())->toBe(1);
});

test('não se regista pagamento no local numa marcação pendente ou já paga', function () {
    $barber = User::factory()->barber()->create();

    $pending = confirmedAppointment(barber: $barber, extra: ['status' => Status::Pending]);
    $this->actingAs($barber)
        ->post(route('appointments.on-site-payment', $pending), ['method' => 'cash'])
        ->assertForbidden();

    $paid = confirmedAppointment(barber: $barber);
    payAppointment($paid);
    $this->actingAs($barber)
        ->post(route('appointments.on-site-payment', $paid), ['method' => 'cash'])
        ->assertForbidden();

    expect(Payment::where('appointment_id', $pending->id)->count())->toBe(0)
        ->and(Payment::where('appointment_id', $paid->id)->count())->toBe(1);
});

test('o cliente vê o popup "tens de pagar" na marcação confirmada por pagar', function () {
    $appointment = confirmedAppointment();

    $this->actingAs($appointment->customer)
        ->get(route('appointments.index'))
        ->assertOk()
        ->assertSee('data-tip="', false)
        ->assertSee('tens de pagar até', false);
});

test('não há popup se a marcação está paga, pendente ou concluída', function () {
    $client = User::factory()->client()->create();

    $paid = confirmedAppointment($client);
    payAppointment($paid);
    confirmedAppointment($client, extra: ['status' => Status::Pending]);
    confirmedAppointment($client, extra: ['status' => Status::Completed]);

    $this->actingAs($client)
        ->get(route('appointments.index'))
        ->assertOk()
        ->assertDontSee('data-tip=', false);
});

test('o comando de limpeza repõe como confirmadas as concluídas por pagar', function () {
    $client = User::factory()->client()->create();
    $unpaid = confirmedAppointment($client, extra: ['status' => Status::Completed]);
    $paid = confirmedAppointment($client, extra: ['status' => Status::Completed]);
    payAppointment($paid);

    $this->artisan('appointments:fix-unpaid-completed')->assertSuccessful();
    expect($unpaid->fresh()->status)->toBe(Status::Completed); // simulação: não altera nada

    $this->artisan('appointments:fix-unpaid-completed', ['--apply' => true])->assertSuccessful();

    expect($unpaid->fresh()->status)->toBe(Status::Confirmed)
        ->and($paid->fresh()->status)->toBe(Status::Completed);
});
