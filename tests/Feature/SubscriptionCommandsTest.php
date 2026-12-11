<?php

use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Notifications\SubscriptionWindowOpened;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

// F8 — comandos agendados.

test('subscriptions:expire expira as terminadas e apaga compras abandonadas', function () {
    $terminada = Subscription::factory()->create([
        'start_date' => today()->subMonth()->toDateString(),
        'end_date' => today()->subDay()->toDateString(),
    ]);
    $emCurso = Subscription::factory()->create();

    $abandonada = Subscription::factory()->pendente()->create();
    $abandonada->forceFill(['created_at' => now()->subHours(25)])->save();

    $recente = Subscription::factory()->pendente()->create();

    $paga = Subscription::factory()->pendente()->create();
    $paga->forceFill(['created_at' => now()->subHours(30)])->save();
    Payment::create([
        'subscription_id' => $paga->id, 'payer_id' => $paga->user_id,
        'amount' => 25, 'method' => 'card', 'status' => 'pending',
    ]);

    $this->artisan('subscriptions:expire')->assertSuccessful();

    expect($terminada->fresh()->status)->toBe(SubscriptionStatus::Expired)
        ->and($emCurso->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and(Subscription::find($abandonada->id))->toBeNull()
        ->and(Subscription::find($recente->id))->not->toBeNull()
        ->and(Subscription::find($paga->id))->not->toBeNull();
});

test('subscriptions:notify-window avisa no dia em que abre a janela', function () {
    Notification::fake();
    $sub = annualSubscription();

    // Dia em que abre a janela de daqui a dois meses (1.º dia - 15 dias).
    $abre = today()->startOfMonth()->addMonths(2)->subDays(15);

    Carbon::setTestNow($abre->copy()->setTime(9, 0));
    $this->artisan('subscriptions:notify-window')->assertSuccessful();
    Notification::assertSentTo($sub->user, SubscriptionWindowOpened::class);

    Notification::fake();
    Carbon::setTestNow($abre->copy()->addDay()->setTime(9, 0));
    $this->artisan('subscriptions:notify-window')->assertSuccessful();
    Notification::assertNothingSent();

    Carbon::setTestNow();
});

test('os comandos estao agendados', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('subscriptions:expire')
        ->expectsOutputToContain('subscriptions:notify-window')
        ->assertSuccessful();
});
