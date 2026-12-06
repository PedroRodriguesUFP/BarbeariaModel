<?php

use App\Enums\Status;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Services\GoogleCalendarService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['nagerholidays.com/api/v4/Holidays/PT/*' => Http::response([], 200)]);
});

function calendarBarberFixture(): array
{
    $barber = User::factory()->barber()->create();
    $service = Service::factory()->create(['duration_minutes' => 30]);
    $barber->services()->attach($service->id);
    $barber->workingHours()->create([
        'day_of_week' => Carbon::now()->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '18:00:00',
    ]);

    return [$barber, $service];
}

function mockGoogleBusyEvents(array $events = []): void
{
    $calendar = Mockery::mock(GoogleCalendarService::class);
    $calendar->shouldReceive('busyEventsForCalendar')->andReturn($events);
    $calendar->shouldReceive('hasBusyConflict')->andReturnFalse();

    app()->instance(GoogleCalendarService::class, $calendar);
}

test('barber can view their monthly calendar and invalid months fall back safely', function () {
    $this->travelTo(Carbon::parse('2027-01-15 09:00:00'));
    [$barber, $service] = calendarBarberFixture();
    $appointment = Appointment::create([
        'date' => '2027-01-20',
        'time' => '10:00',
        'customer_id' => User::factory()->client()->create(['name' => 'Ana Cliente'])->id,
        'service_id' => $service->id,
        'barber_id' => $barber->id,
    ]);
    mockGoogleBusyEvents();

    $this->actingAs($barber)
        ->get(route('calendar.mine', ['month' => '2027-01']))
        ->assertOk()
        ->assertSee('Ana Cliente')
        ->assertSee('2026-12')
        ->assertSee('2027-02');

    $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);

    $this->actingAs($barber)
        ->get(route('calendar.mine', ['month' => 'not-a-month']))
        ->assertOk();
});

test('admin can list barbers and inspect a barber calendar while clients are refused', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create(['name' => 'Rui Martins']);
    $client = User::factory()->client()->create();
    mockGoogleBusyEvents();

    $this->actingAs($admin)
        ->get(route('barbers.index'))
        ->assertOk()
        ->assertSee('Rui Martins');

    $this->actingAs($admin)
        ->get(route('barbers.calendar', $barber))
        ->assertOk();

    $this->actingAs($client)
        ->get(route('barbers.calendar', $barber))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('barbers.calendar', $client))
        ->assertNotFound();
});

test('barber walk-in form lists only that barbers services and available clients', function () {
    $this->travelTo(Carbon::parse('2027-01-04 09:00:00'));
    [$barber, $service] = calendarBarberFixture();
    $otherBarberService = Service::factory()->create(['name' => 'Outro serviço']);
    User::factory()->client()->create(['name' => 'Ana Cliente']);
    mockGoogleBusyEvents();

    $this->actingAs($barber)
        ->get(route('calendar.appointments.create'))
        ->assertOk()
        ->assertSee('Ana Cliente')
        ->assertSee($service->name)
        ->assertDontSee($otherBarberService->name);
});

test('barber can create walk-in and existing-client appointments with PRG feedback', function () {
    $this->travelTo(Carbon::parse('2027-01-04 09:00:00'));
    [$barber, $service] = calendarBarberFixture();
    $client = User::factory()->client()->create();
    mockGoogleBusyEvents();

    $this->actingAs($barber)
        ->post(route('calendar.appointments.store'), [
            'date' => '2027-01-04',
            'time' => '10:00',
            'service_id' => $service->id,
            'client_type' => 'walk_in',
            'walk_in_name' => 'Cliente sem conta',
            'walk_in_phone' => '912345678',
        ])
        ->assertRedirect(route('calendar.mine'))
        ->assertSessionHas('success');

    $walkIn = Appointment::where('walk_in_name', 'Cliente sem conta')->firstOrFail();
    expect($walkIn->customer_id)->toBeNull()
        ->and($walkIn->walk_in_phone)->toBe('912345678')
        ->and($walkIn->isWalkIn())->toBeTrue();

    $this->post(route('calendar.appointments.store'), [
        'date' => '2027-01-04',
        'time' => '11:00',
        'service_id' => $service->id,
        'client_type' => 'existing',
        'customer_id' => $client->id,
    ])
        ->assertRedirect(route('calendar.mine'))
        ->assertSessionHas('success');

    expect(Appointment::where('customer_id', $client->id)->sole()->status)->toBe(Status::Pending);
});

test('walk-in booking validates client service and availability', function () {
    $this->travelTo(Carbon::parse('2027-01-04 09:00:00'));
    [$barber, $service] = calendarBarberFixture();
    $otherService = Service::factory()->create();
    mockGoogleBusyEvents();

    $this->actingAs($barber)
        ->post(route('calendar.appointments.store'), [
            'date' => '2027-01-04',
            'time' => '10:00',
            'service_id' => $otherService->id,
            'client_type' => 'walk_in',
            'walk_in_name' => 'Cliente',
        ])
        ->assertSessionHasErrors('service_id');

    $this->post(route('calendar.appointments.store'), [
        'date' => '2027-01-04',
        'time' => '10:00',
        'service_id' => $service->id,
        'client_type' => 'existing',
        'customer_id' => User::factory()->barber()->create()->id,
    ])->assertSessionHasErrors('customer_id');

    $this->post(route('calendar.appointments.store'), [
        'date' => '2027-01-04',
        'time' => '10:00',
        'service_id' => $service->id,
        'client_type' => 'walk_in',
        'walk_in_name' => 'Primeiro cliente',
    ])
        ->assertRedirect(route('calendar.mine'))
        ->assertSessionHas('success');

    $this->post(route('calendar.appointments.store'), [
        'date' => '2027-01-04',
        'time' => '10:00',
        'service_id' => $service->id,
        'client_type' => 'walk_in',
        'walk_in_name' => 'Segundo cliente',
    ])->assertSessionHasErrors('time');

    expect(Appointment::where('barber_id', $barber->id)->count())->toBe(1);
});

test('clients and guests cannot use barber walk-in routes', function () {
    $barber = User::factory()->barber()->create();

    $this->get(route('calendar.appointments.create'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->client()->create())
        ->get(route('calendar.appointments.create'))
        ->assertForbidden();

    $this->actingAs($barber)
        ->post(route('calendar.appointments.store'), [])
        ->assertSessionHasErrors(['date', 'time', 'service_id', 'client_type']);
});
