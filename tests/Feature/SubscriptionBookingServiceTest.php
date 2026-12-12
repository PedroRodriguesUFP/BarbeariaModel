<?php

use App\Enums\SubscriptionStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\SubscriptionBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// F3 — SubscriptionBookingService: quota, janela, bloco e tradução de erros da BD.

beforeEach(function () {
    subscriptionFakeExternal();
    $this->service = Service::factory()->create(['duration_minutes' => 30]);
    $this->barber = subscriptionBarber($this->service);
    $this->bookings = app(SubscriptionBookingService::class);
});

function bookingData($test, string $date, string $time = '10:00'): array
{
    return [
        'date' => $date,
        'time' => $time,
        'barber_id' => $test->barber->id,
        'service_id' => $test->service->id,
    ];
}

function validationMessages(callable $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    throw new RuntimeException('Esperava uma ValidationException.');
}

test('quotaForMonth da a quota do plano dentro do periodo e 0 fora', function () {
    $sub = Subscription::factory()->create(); // mensal, 2 por mês
    $fora = CarbonImmutable::instance($sub->end_date)->addMonths(2);

    expect($this->bookings->quotaForMonth($sub, today()))->toBe(2)
        ->and($this->bookings->quotaForMonth($sub, $fora))->toBe(0);
});

test('janela D1: abre booking_window_days antes do inicio do mes', function () {
    $plan = SubscriptionPlan::factory()->make(['booking_window_days' => 15]);
    $sub = Subscription::factory()->make();
    $sub->setRelation('plan', $plan);

    $data = CarbonImmutable::parse('2027-03-10');

    expect($this->bookings->windowOpensOn($sub, $data)->toDateString())->toBe('2027-02-14')
        ->and($this->bookings->canBookInWindow($sub, $data, CarbonImmutable::parse('2027-02-13')))->toBeFalse()
        ->and($this->bookings->canBookInWindow($sub, $data, CarbonImmutable::parse('2027-02-14')))->toBeTrue();
});

test('book cria marcacao coberta, sem pagamento', function () {
    $sub = Subscription::factory()->create();

    $a = $this->bookings->book($sub, bookingData($this, today()->addDay()->toDateString()));

    expect($a->subscription_id)->toBe($sub->id)
        ->and($a->fresh()->booked_in_bulk)->toBeFalse()
        ->and($a->customer_id)->toBe($sub->user_id)
        ->and(Payment::count())->toBe(0)
        ->and($a->canBePaidBy($sub->user))->toBeFalse();
});

test('book recusa a 3.a marcacao do mes com mensagem em portugues', function () {
    $sub = Subscription::factory()->create();
    $dia = today()->addDay()->toDateString();

    $this->bookings->book($sub, bookingData($this, $dia, '10:00'));
    $this->bookings->book($sub, bookingData($this, $dia, '11:00'));

    $erros = validationMessages(fn () => $this->bookings->book($sub, bookingData($this, $dia, '12:00')));

    expect($erros['date'][0])->toContain('Já usou as 2 marcações')
        ->and(Appointment::count())->toBe(2);
});

test('book recusa com a janela fechada e diz quando abre', function () {
    $sub = annualSubscription();
    $data = today()->startOfMonth()->addMonths(2)->addDays(9);

    $erros = validationMessages(fn () => $this->bookings->book($sub, bookingData($this, $data->toDateString())));

    expect($erros['date'][0])->toContain('só abre a')
        ->and($erros['date'][0])->toContain($data->copy()->startOfMonth()->subDays(15)->format('d/m/Y'));
});

test('book recusa subscricao suspensa e data fora do periodo', function () {
    $suspensa = Subscription::factory()->suspensa()->create();
    $erros = validationMessages(fn () => $this->bookings->book($suspensa, bookingData($this, today()->addDay()->toDateString())));
    expect($erros['date'][0])->toBe('A sua subscrição não está ativa.');

    $sub = Subscription::factory()->create();
    $depois = CarbonImmutable::instance($sub->end_date)->addDay()->toDateString();
    $erros = validationMessages(fn () => $this->bookings->book($sub, bookingData($this, $depois)));
    expect($erros['date'][0])->toContain('período da subscrição');
});

test('book recusa barbeiro indisponivel', function () {
    $sub = Subscription::factory()->create();
    $dia = today()->addDay()->toDateString();

    $erros = validationMessages(fn () => $this->bookings->book($sub, bookingData($this, $dia, '22:00')));

    expect($erros['time'][0])->toContain('não está disponível');
});

test('guard traduz o erro BQ001 do trigger em erro de validacao', function () {
    $sub = Subscription::factory()->create();
    $dia = today()->addDay()->toDateString();
    $this->bookings->book($sub, bookingData($this, $dia, '10:00'));
    $this->bookings->book($sub, bookingData($this, $dia, '11:00'));

    // Contorna o serviço e vai direto à BD: o trigger é a última barreira.
    $erros = validationMessages(fn () => $this->bookings->guard(fn () => DB::transaction(fn () => Appointment::factory()->create([
        'customer_id' => $sub->user_id,
        'barber_id' => $this->barber->id,
        'service_id' => $this->service->id,
        'subscription_id' => $sub->id,
        'date' => $dia,
        'time' => '15:00',
    ]))));

    expect($erros['date'][0])->toBe('Já usou todas as marcações da sua subscrição neste mês.');
});

test('bookBulk marca varios meses de uma vez, ignorando a janela', function () {
    $sub = annualSubscription();
    $m2 = today()->startOfMonth()->addMonths(2);
    $m3 = today()->startOfMonth()->addMonths(3);

    $criadas = $this->bookings->bookBulk($sub, [
        bookingData($this, $m2->copy()->addDays(9)->toDateString(), '10:00'),
        bookingData($this, $m2->copy()->addDays(19)->toDateString(), '10:00'),
        bookingData($this, $m3->copy()->addDays(9)->toDateString(), '10:00'),
        bookingData($this, $m3->copy()->addDays(19)->toDateString(), '10:00'),
    ]);

    expect($criadas)->toHaveCount(4)
        ->and(Appointment::where('subscription_id', $sub->id)->where('booked_in_bulk', true)->count())->toBe(4);

    $meses = collect($this->bookings->remainingByMonth($sub))->keyBy('month');
    expect($meses[$m2->format('Y-m')]['remaining'])->toBe(0)
        ->and($meses[$m3->format('Y-m')]['remaining'])->toBe(0);
});

test('bookBulk e tudo ou nada: a quota estourada numa linha cancela o bloco', function () {
    $sub = annualSubscription();
    $m2 = today()->startOfMonth()->addMonths(2);

    $erros = validationMessages(fn () => $this->bookings->bookBulk($sub, [
        bookingData($this, $m2->copy()->addDays(3)->toDateString(), '10:00'),
        bookingData($this, $m2->copy()->addDays(4)->toDateString(), '10:00'),
        bookingData($this, $m2->copy()->addDays(5)->toDateString(), '10:00'),
    ]));

    expect($erros)->toHaveKey('items.2.date')
        ->and(Appointment::count())->toBe(0);
});

test('bookBulk recusa linhas sobrepostas e plano sem bloco', function () {
    $sub = annualSubscription();
    $dia = today()->startOfMonth()->addMonths(2)->addDays(3)->toDateString();

    $erros = validationMessages(fn () => $this->bookings->bookBulk($sub, [
        bookingData($this, $dia, '10:00'),
        bookingData($this, $dia, '10:15'),
    ]));
    expect($erros)->toHaveKey('items.1.time');

    $semBloco = annualSubscription(['allows_bulk_booking' => false, 'name' => 'Sem bloco']);
    $erros = validationMessages(fn () => $this->bookings->bookBulk($semBloco, [bookingData($this, $dia)]));
    expect($erros['items'][0])->toContain('não permite marcação em bloco');
});

test('remainingByMonth cobre todos os meses do periodo', function () {
    $sub = annualSubscription();
    $esperado = today()->day === 1 ? 12 : 13;

    $meses = $this->bookings->remainingByMonth($sub);

    expect($meses)->toHaveCount($esperado)
        ->and($meses[0]['remaining'])->toBe(2)
        ->and($meses[0]['window_open'])->toBeTrue()
        ->and($sub->status)->toBe(SubscriptionStatus::Active);
});
