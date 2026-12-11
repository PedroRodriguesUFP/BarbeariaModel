<?php

use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Os testes correm dentro de uma transação (RefreshDatabase). No PostgreSQL um
// erro aborta a transação inteira, por isso cada operação que deve falhar corre
// num savepoint (transação aninhada).
function emSavepoint(callable $fn): mixed
{
    return DB::transaction($fn);
}

// F2 — esquema, models, factories e seeder das subscrições.

test('factories de plano e subscricao criam registos validos', function () {
    $plan = SubscriptionPlan::factory()->create();
    $sub = Subscription::factory()->create(['subscription_plan_id' => $plan->id]);

    expect($plan->billing_period)->toBe(BillingPeriod::Monthly)
        ->and($plan->cuts_per_month)->toBe(2)
        ->and($plan->booking_window_days)->toBe(15)
        ->and($sub->status)->toBe(SubscriptionStatus::Active)
        ->and($sub->plan->is($plan))->toBeTrue()
        ->and($sub->user->isClient())->toBeTrue();
});

test('seeder cria o plano mensal e o anual e e idempotente', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    $this->seed(SubscriptionPlanSeeder::class);

    expect(SubscriptionPlan::count())->toBe(2)
        ->and(SubscriptionPlan::where('billing_period', 'monthly')->value('monthly_price'))->toBe('25.00')
        ->and(SubscriptionPlan::where('billing_period', 'yearly')->value('monthly_price'))->toBe('250.00');
});

test('endDateFor calcula o ultimo dia do periodo (mensal e anual)', function () {
    $mensal = SubscriptionPlan::factory()->mensal()->make();
    $anual = SubscriptionPlan::factory()->anual()->make();

    expect($mensal->endDateFor(CarbonImmutable::parse('2026-03-10'))->toDateString())->toBe('2026-04-09')
        ->and($mensal->endDateFor(CarbonImmutable::parse('2026-01-31'))->toDateString())->toBe('2026-02-27')
        ->and($anual->endDateFor(CarbonImmutable::parse('2026-03-10'))->toDateString())->toBe('2027-03-09')
        ->and($anual->endDateFor(CarbonImmutable::parse('2028-02-29'))->toDateString())->toBe('2029-02-27');
});

test('RN-S07: so uma subscricao viva por cliente', function () {
    $client = User::factory()->client()->create();
    Subscription::factory()->create(['user_id' => $client->id]);

    expect(fn () => emSavepoint(fn () => Subscription::factory()->pendente()->create(['user_id' => $client->id])))
        ->toThrow(QueryException::class);

    // Uma subscricao expirada nao conta como viva.
    Subscription::factory()->expirada()->create(['user_id' => $client->id]);
    expect($client->subscriptions()->count())->toBe(2)
        ->and($client->liveSubscription()?->status)->toBe(SubscriptionStatus::Active)
        ->and($client->activeSubscription())->not->toBeNull();
});

test('RN-S01: billing_period invalido e recusado pela BD', function () {
    // Direto na tabela: o cast para BillingPeriod recusaria antes de chegar à BD.
    expect(fn () => emSavepoint(fn () => DB::table('subscription_plans')->insert([
        'name' => 'Semanal', 'monthly_price' => 5, 'cuts_per_month' => 1, 'billing_period' => 'weekly',
    ])))->toThrow(QueryException::class);
});

test('RN-S08: pagamento tem exatamente uma origem', function () {
    $sub = Subscription::factory()->create();

    $pagamento = Payment::create([
        'payer_id' => $sub->user_id,
        'subscription_id' => $sub->id,
        'amount' => 25,
        'method' => 'card',
        'status' => 'pending',
    ]);

    expect($pagamento->subscription->is($sub))->toBeTrue()
        ->and($pagamento->appointment_id)->toBeNull();

    // Sem origem nenhuma -> CHECK ck_payments_single_origin.
    expect(fn () => emSavepoint(fn () => Payment::create([
        'payer_id' => $sub->user_id,
        'amount' => 25,
        'method' => 'card',
        'status' => 'pending',
    ])))->toThrow(QueryException::class);
});

test('trigger RN05: a 3.a marcacao do mes e recusada (BQ001) e cancelar liberta quota', function () {
    $sub = Subscription::factory()->create(); // plano com 2 marcacoes por mes
    $hoje = today()->toDateString();

    $marcar = fn (string $hora, array $extra = []) => emSavepoint(fn () => Appointment::factory()->create(array_merge([
        'customer_id' => $sub->user_id,
        'subscription_id' => $sub->id,
        'date' => $hoje,
        'time' => $hora,
    ], $extra)));

    $primeira = $marcar('10:00');
    $marcar('11:00');

    try {
        $marcar('12:00');
        $this->fail('A 3.a marcacao devia ser recusada.');
    } catch (QueryException $e) {
        expect($e->getMessage())->toContain('BQ001');
    }

    $primeira->update(['status' => 'cancelled']);

    expect($marcar('12:00')->subscription->is($sub))->toBeTrue();
});

test('trigger RN05: subscricao nao ativa recusa marcacoes (BQ002)', function () {
    $sub = Subscription::factory()->suspensa()->create();

    try {
        emSavepoint(fn () => Appointment::factory()->create([
            'customer_id' => $sub->user_id,
            'subscription_id' => $sub->id,
            'date' => today()->toDateString(),
            'time' => '10:00',
        ]));
        $this->fail('Subscricao suspensa devia recusar.');
    } catch (QueryException $e) {
        expect($e->getMessage())->toContain('BQ002');
    }
});
