<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Subscrições (F3–F8)
|--------------------------------------------------------------------------
*/

// Barbeiro ativo que faz $service e trabalha todos os dias das 09:00 às 20:00.
function subscriptionBarber(\App\Models\Service $service): \App\Models\User
{
    $barber = \App\Models\User::factory()->barber()->create();
    $barber->services()->attach($service->id);

    foreach (range(0, 6) as $day) {
        $barber->workingHours()->create([
            'day_of_week' => $day,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);
    }

    return $barber;
}

// Sem feriados e sem pedidos à rede.
function subscriptionFakeExternal(): void
{
    \Illuminate\Support\Facades\Cache::flush();
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake(['nagerholidays.com/api/v4/Holidays/*' => \Illuminate\Support\Facades\Http::response([], 200)]);
}

// Subscrição anual ativa (período longo: dá para marcar vários meses).
function annualSubscription(array $planState = []): \App\Models\Subscription
{
    $plan = \App\Models\SubscriptionPlan::factory()->anual()->create($planState);

    return \App\Models\Subscription::factory()->create([
        'subscription_plan_id' => $plan->id,
        'end_date' => $plan->endDateFor(today())->toDateString(),
    ]);
}
