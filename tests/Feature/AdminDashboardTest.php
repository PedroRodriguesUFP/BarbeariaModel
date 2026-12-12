<?php

use App\Enums\Status;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;

test('admin dashboard opens with data', function () {
    $admin = User::factory()->admin()->create();
    $client = User::factory()->client()->create();
    $barber = User::factory()->barber()->create();

    $appointment = Appointment::create([
        'date' => now()->toDateString(),
        'time' => '10:00',
        'customer_id' => $client->id,
        'service_id' => Service::factory()->create()->id,
        'barber_id' => $barber->id,
    ]);

    Payment::create([
        'appointment_id' => $appointment->id,
        'payer_id' => $client->id,
        'amount' => 25,
        'method' => 'card',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk();
});

test('admin dashboard opens on an empty database', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk();
});

test('admin dashboard aggregates appointment and revenue metrics for the selected periods', function () {
    $this->travelTo(Carbon::parse('2026-12-15 12:00:00'));

    $admin = User::factory()->admin()->create();
    $client = User::factory()->client()->create();
    $barber = User::factory()->barber()->create();
    $service = Service::factory()->create();
    $createAppointment = function (string $date, Status $status) use ($client, $barber, $service): Appointment {
        return Appointment::create([
            'date' => $date,
            'status' => $status,
            'customer_id' => $client->id,
            'barber_id' => $barber->id,
            'service_id' => $service->id,
        ]);
    };

    $createAppointment('2026-12-15', Status::Confirmed);
    $cancelledAppointment = $createAppointment('2026-12-15', Status::Cancelled);
    $createAppointment('2026-12-01', Status::Completed);
    $createAppointment('2026-11-16', Status::Completed);
    $createAppointment('2026-11-15', Status::Completed);

    Payment::create([
        'appointment_id' => $cancelledAppointment->id,
        'payer_id' => $client->id,
        'amount' => 25,
        'method' => 'card',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    Payment::create([
        'appointment_id' => $cancelledAppointment->id,
        'payer_id' => $client->id,
        'amount' => 200,
        'method' => 'card',
        'status' => 'paid',
        'paid_at' => '2026-05-01 12:00:00',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertViewHas('kpis.appointmentsToday', 2)
        ->assertViewHas('kpis.appointmentsMonth', 3)
        ->assertViewHas('kpis.cancelRate', 25)
        ->assertViewHas('kpis.revenueMonth', 25.0)
        ->assertViewHas('kpis.revenueTotal', 225.0)
        ->assertViewHas('charts.perDay.data.29', 2)
        ->assertViewHas('charts.revenue.data.5', 25.0);
});

test('service knows its appointments', function () {
    $service = Service::factory()->create();
    $client = User::factory()->client()->create();

    Appointment::create([
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00',
        'customer_id' => $client->id,
        'service_id' => $service->id,
        'barber_id' => User::factory()->barber()->create()->id,
    ]);

    expect($service->appointments()->count())->toBe(1);
});

test('client is forbidden from the admin dashboard', function () {
    $client = User::factory()->client()->create();

    $this->actingAs($client)
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});
