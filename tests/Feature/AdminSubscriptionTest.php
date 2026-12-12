<?php

use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;

// F7 — admin: planos, subscritores, suspender/reativar e KPIs.

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

test('admin ve, cria e edita planos', function () {
    SubscriptionPlan::factory()->create(['name' => 'Plano Base']);

    $this->actingAs($this->admin)
        ->get(route('admin.subscription-plans.index'))
        ->assertOk()
        ->assertSee('Plano Base');

    $this->actingAs($this->admin)->get(route('admin.subscription-plans.create'))->assertOk();

    $this->actingAs($this->admin)
        ->post(route('admin.subscription-plans.store'), [
            'name' => 'Plano Premium',
            'monthly_price' => '40',
            'cuts_per_month' => 4,
            'billing_period' => 'monthly',
            'booking_window_days' => 10,
            'allows_bulk_booking' => '1',
            'active' => '1',
        ])
        ->assertRedirect(route('admin.subscription-plans.index'));

    $plan = SubscriptionPlan::where('name', 'Plano Premium')->sole();
    expect($plan->cuts_per_month)->toBe(4)->and($plan->allows_bulk_booking)->toBeTrue();

    $this->actingAs($this->admin)->get(route('admin.subscription-plans.edit', $plan))->assertOk();

    // Checkboxes desmarcadas = false.
    $this->actingAs($this->admin)
        ->put(route('admin.subscription-plans.update', $plan), [
            'name' => 'Plano Premium',
            'monthly_price' => '45',
            'cuts_per_month' => 4,
            'billing_period' => 'monthly',
            'booking_window_days' => 10,
        ])
        ->assertRedirect(route('admin.subscription-plans.index'));

    $plan->refresh();
    expect($plan->monthly_price)->toBe('45.00')
        ->and($plan->allows_bulk_booking)->toBeFalse()
        ->and($plan->active)->toBeFalse();
});

test('validacao do plano: quota minima 1 e periodo valido', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.subscription-plans.store'), [
            'name' => 'Mau',
            'monthly_price' => '-1',
            'cuts_per_month' => 0,
            'billing_period' => 'weekly',
            'booking_window_days' => -1,
        ])
        ->assertSessionHasErrors(['monthly_price', 'cuts_per_month', 'billing_period', 'booking_window_days']);
});

test('apagar plano com subscricoes desativa-o; sem subscricoes apaga', function () {
    $usado = Subscription::factory()->create()->plan;
    $livre = SubscriptionPlan::factory()->create();

    $this->actingAs($this->admin)->delete(route('admin.subscription-plans.destroy', $usado))->assertRedirect();
    $this->actingAs($this->admin)->delete(route('admin.subscription-plans.destroy', $livre))->assertRedirect();

    expect($usado->fresh()->active)->toBeFalse()
        ->and(SubscriptionPlan::find($livre->id))->toBeNull();
});

test('admin lista subscritores, filtra, suspende e reativa', function () {
    $sub = Subscription::factory()->create();
    Subscription::factory()->expirada()->create();

    $this->actingAs($this->admin)
        ->get(route('admin.subscriptions.index'))
        ->assertOk()
        ->assertSee($sub->user->name);

    $this->actingAs($this->admin)
        ->get(route('admin.subscriptions.index', ['estado' => 'expired']))
        ->assertOk()
        ->assertDontSee($sub->user->email);

    $this->actingAs($this->admin)->patch(route('admin.subscriptions.suspend', $sub))->assertSessionHas('success');
    expect($sub->fresh()->status)->toBe(SubscriptionStatus::Suspended);

    $this->actingAs($this->admin)->patch(route('admin.subscriptions.reactivate', $sub))->assertSessionHas('success');
    expect($sub->fresh()->status)->toBe(SubscriptionStatus::Active);
});

test('nao reativa uma subscricao cujo periodo ja acabou', function () {
    $sub = Subscription::factory()->suspensa()->create([
        'start_date' => today()->subMonths(2)->toDateString(),
        'end_date' => today()->subDay()->toDateString(),
    ]);

    $this->actingAs($this->admin)
        ->patch(route('admin.subscriptions.reactivate', $sub))
        ->assertSessionHas('error');

    expect($sub->fresh()->status)->toBe(SubscriptionStatus::Suspended);
});

test('cliente e barbeiro nao acedem a gestao de subscricoes', function () {
    $sub = Subscription::factory()->create();

    foreach ([$sub->user, User::factory()->barber()->create()] as $user) {
        $this->actingAs($user)->get(route('admin.subscription-plans.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.subscriptions.index'))->assertForbidden();
        $this->actingAs($user)->patch(route('admin.subscriptions.suspend', $sub))->assertForbidden();
    }

    expect($sub->fresh()->status)->toBe(SubscriptionStatus::Active);
});

test('painel mostra subscricoes ativas e receita de subscricoes do mes', function () {
    $sub = Subscription::factory()->create();
    Subscription::factory()->expirada()->create();

    Payment::create([
        'subscription_id' => $sub->id,
        'payer_id' => $sub->user_id,
        'amount' => 25,
        'method' => 'card',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertViewHas('kpis.subscriptionsActive', 1)
        ->assertViewHas('kpis.subscriptionRevenueMonth', 25.0);
});
