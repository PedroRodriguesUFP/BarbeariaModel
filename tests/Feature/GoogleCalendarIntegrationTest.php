<?php

use App\Enums\Status;
use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Services\GoogleCalendarService;
use Carbon\Carbon;
use GuzzleHttp\Client;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

function googleCalendarConnectedBarber(): User
{
    $barber = User::factory()->barber()->create();
    $barber->forceFill([
        'google_calendar_google_id' => 'google-calendar-'.$barber->id,
        'google_calendar_email' => 'barber'.$barber->id.'@example.com',
        'google_calendar_refresh_token' => 'refresh-token-'.$barber->id,
        'google_calendar_access_token' => 'access-token-'.$barber->id,
        'google_calendar_token_expires_at' => now()->addHour(),
    ])->save();

    return $barber;
}

function googleCalendarBookingFixture(string $date): array
{
    $service = Service::factory()->create(['duration_minutes' => 30]);
    $barber = User::factory()->barber()->create();
    $barber->services()->attach($service->id);
    $barber->workingHours()->create([
        'day_of_week' => Carbon::parse($date, 'Europe/Lisbon')->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '18:00:00',
    ]);

    return [$barber, $service];
}

beforeEach(function () {
    Http::preventStrayRequests();
});

test('barber Google connection requests offline event access without changing login routes', function () {
    $barber = User::factory()->barber()->create();
    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('redirectUrl')
        ->once()
        ->with(config('services.google.calendar_redirect'))
        ->andReturnSelf();
    $provider->shouldReceive('scopes')
        ->once()
        ->with(['https://www.googleapis.com/auth/calendar.events.owned'])
        ->andReturnSelf();
    $provider->shouldReceive('setHttpClient')
        ->once()
        ->with(Mockery::type(Client::class))
        ->andReturnSelf();
    $provider->shouldReceive('with')
        ->once()
        ->with(['access_type' => 'offline', 'prompt' => 'consent'])
        ->andReturnSelf();
    $provider->shouldReceive('redirect')
        ->once()
        ->andReturn(redirect('https://accounts.google.com/oauth2/authorize'));

    Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);

    $this->actingAs($barber)
        ->get(route('barber.google-calendar.connect'))
        ->assertRedirect('https://accounts.google.com/oauth2/authorize');
});

test('barber callback stores encrypted calendar tokens and queues existing confirmed bookings', function () {
    Bus::fake();
    $barber = User::factory()->barber()->create();
    $service = Service::factory()->create();
    $appointment = Appointment::create([
        'date' => now()->addWeek()->toDateString(),
        'time' => '10:00',
        'status' => Status::Confirmed,
        'customer_id' => User::factory()->client()->create()->id,
        'service_id' => $service->id,
        'barber_id' => $barber->id,
    ]);
    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('redirectUrl')->once()->andReturnSelf();
    $provider->shouldReceive('scopes')->once()->andReturnSelf();
    $provider->shouldReceive('setHttpClient')
        ->once()
        ->with(Mockery::type(Client::class))
        ->andReturnSelf();
    $provider->shouldReceive('user')->once()->andReturn(SocialiteUser::fake([
        'id' => 'google-calendar-account',
        'email' => 'calendar@example.com',
        'token' => 'plain-access-token',
        'refreshToken' => 'plain-refresh-token',
        'expiresIn' => 3600,
    ]));
    Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);

    $this->actingAs($barber)
        ->get(route('barber.google-calendar.callback'))
        ->assertRedirect(route('barber.availability'))
        ->assertSessionHas('success');

    $storedBarber = $barber->fresh();
    expect($storedBarber->google_calendar_email)->toBe('calendar@example.com')
        ->and($storedBarber->google_calendar_refresh_token)->toBe('plain-refresh-token')
        ->and($storedBarber->google_calendar_access_token)->toBe('plain-access-token');

    expect(DB::table('users')->where('id', $barber->id)->value('google_calendar_refresh_token'))
        ->not->toBe('plain-refresh-token');

    Bus::assertDispatched(SyncAppointmentToGoogleCalendar::class, fn (SyncAppointmentToGoogleCalendar $job): bool => $job->appointmentId === $appointment->id);
});

test('only confirmed appointment changes are queued for Google synchronization', function () {
    Bus::fake();
    $client = User::factory()->client()->create();
    $barber = User::factory()->barber()->create();
    $service = Service::factory()->create();
    $appointment = Appointment::create([
        'date' => now()->addWeek()->toDateString(),
        'time' => '10:00',
        'customer_id' => $client->id,
        'service_id' => $service->id,
        'barber_id' => $barber->id,
    ]);

    Bus::assertNotDispatched(SyncAppointmentToGoogleCalendar::class);

    $appointment->update(['status' => Status::Confirmed]);

    Bus::assertDispatchedTimes(SyncAppointmentToGoogleCalendar::class, 1);

    $appointment->forceFill([
        'google_calendar_event_id' => 'existing-google-event',
        'google_calendar_user_id' => $barber->id,
    ])->saveQuietly();
    $appointment->update(['status' => Status::Cancelled]);

    Bus::assertDispatchedTimes(SyncAppointmentToGoogleCalendar::class, 2);
});

test('Google events that overlap a booking block barber availability', function () {
    $date = Carbon::now('Europe/Lisbon')->next(Carbon::MONDAY)->toDateString();
    [$barber, $service] = googleCalendarBookingFixture($date);
    $barber->forceFill([
        'google_calendar_refresh_token' => 'refresh-token',
        'google_calendar_access_token' => 'access-token',
        'google_calendar_token_expires_at' => now()->addHour(),
    ])->save();

    $eventStart = Carbon::parse($date.' 10:15', 'Europe/Lisbon');
    $eventEnd = $eventStart->copy()->addMinutes(45);

    Http::fake([
        'nagerholidays.com/api/v4/Holidays/PT/*' => Http::response([], 200),
        'www.googleapis.com/*' => Http::response([
            'items' => [[
                'status' => 'confirmed',
                'start' => ['dateTime' => $eventStart->toRfc3339String()],
                'end' => ['dateTime' => $eventEnd->toRfc3339String()],
            ]],
        ], 200),
    ]);

    expect($barber->isAvailableFor($service, $date, '10:00'))->toBeFalse();

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/calendar/v3/calendars/primary/events')
        && $request->hasHeader('Authorization', 'Bearer access-token'));
});

test('events created by this app are ignored in Google busy checks', function () {
    $barber = googleCalendarConnectedBarber();
    $start = Carbon::parse('2027-07-01 10:00', 'Europe/Lisbon');
    $end = $start->copy()->addMinutes(30);

    Http::fake([
        'www.googleapis.com/*' => Http::response([
            'items' => [[
                'start' => ['dateTime' => $start->toRfc3339String()],
                'end' => ['dateTime' => $end->toRfc3339String()],
                'extendedProperties' => [
                    'private' => ['barbershopAppointmentId' => '123'],
                ],
            ]],
        ], 200),
    ]);

    expect(app(GoogleCalendarService::class)->hasBusyConflict($barber, $start, $end))->toBeFalse();
});

test('Google busy events appear in the barber calendar without exposing their titles', function () {
    $barber = googleCalendarConnectedBarber();
    $start = Carbon::parse('2027-07-12 14:00', 'Europe/Lisbon');
    $end = $start->copy()->addHour();

    Http::fake([
        'www.googleapis.com/*' => Http::response([
            'items' => [[
                'summary' => 'Private appointment title',
                'start' => ['dateTime' => $start->toRfc3339String()],
                'end' => ['dateTime' => $end->toRfc3339String()],
            ]],
        ], 200),
    ]);

    $this->actingAs($barber)
        ->get(route('calendar.mine', ['month' => '2027-07']))
        ->assertOk()
        ->assertSee('Ocupado (Google Calendar)')
        ->assertSee('14:00 - 15:00')
        ->assertDontSee('Private appointment title');
});

test('expired Google access tokens are refreshed before calendar requests', function () {
    $barber = googleCalendarConnectedBarber();
    $barber->forceFill([
        'google_calendar_access_token' => 'expired-access-token',
        'google_calendar_token_expires_at' => now()->subMinute(),
    ])->save();
    $start = Carbon::parse('2027-07-01 10:00', 'Europe/Lisbon');
    $end = $start->copy()->addMinutes(30);

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'fresh-access-token',
            'refresh_token' => 'rotated-refresh-token',
            'expires_in' => 3600,
        ], 200),
        'www.googleapis.com/*' => Http::response(['items' => []], 200),
    ]);

    expect(app(GoogleCalendarService::class)->hasBusyConflict($barber, $start, $end))->toBeFalse();
    expect($barber->fresh()->google_calendar_access_token)->toBe('fresh-access-token')
        ->and($barber->fresh()->google_calendar_refresh_token)->toBe('rotated-refresh-token');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://oauth2.googleapis.com/token'
        && $request['grant_type'] === 'refresh_token'
        && $request['refresh_token'] === 'refresh-token-'.$barber->id);
});

test('Google availability failures stop a booking with a validation message', function () {
    $date = Carbon::now('Europe/Lisbon')->next(Carbon::MONDAY)->toDateString();
    [$barber, $service] = googleCalendarBookingFixture($date);
    $barber->forceFill([
        'google_calendar_refresh_token' => 'refresh-token',
        'google_calendar_access_token' => 'access-token',
        'google_calendar_token_expires_at' => now()->addHour(),
    ])->save();

    Http::fake([
        'nagerholidays.com/api/v4/Holidays/PT/*' => Http::response([], 200),
        'www.googleapis.com/*' => Http::response(['error' => 'calendar unavailable'], 503),
    ]);

    expect(fn () => $barber->isAvailableFor($service, $date, '10:00'))
        ->toThrow(ValidationException::class);
});

test('confirmed appointments are created in Google Calendar with Lisbon time and minimal private details', function () {
    Bus::fake();
    $barber = googleCalendarConnectedBarber();
    $customer = User::factory()->client()->create(['name' => 'Cliente Teste']);
    $service = Service::factory()->create(['name' => 'Corte de cabelo', 'duration_minutes' => 45]);
    $appointment = Appointment::create([
        'date' => '2027-07-01',
        'time' => '10:00',
        'status' => Status::Confirmed,
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'barber_id' => $barber->id,
    ]);

    Http::fake([
        'www.googleapis.com/*' => Http::response([
            'id' => GoogleCalendarService::eventIdFor($appointment->id, $barber->id),
        ], 200),
    ]);

    (new SyncAppointmentToGoogleCalendar($appointment->id))
        ->handle(app(GoogleCalendarService::class));

    $syncedAppointment = $appointment->fresh();
    expect($syncedAppointment->google_calendar_event_id)
        ->toBe(GoogleCalendarService::eventIdFor($appointment->id, $barber->id))
        ->and($syncedAppointment->google_calendar_user_id)->toBe($barber->id)
        ->and($syncedAppointment->google_calendar_sync_error)->toBeNull();

    Http::assertSent(function (Request $request): bool {
        return $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/calendars/primary/events')
            && $request['summary'] === 'Corte de cabelo - Cliente Teste'
            && $request['visibility'] === 'private'
            && $request['start']['timeZone'] === 'Europe/Lisbon'
            && ! isset($request['description']);
    });
});

test('cancelled appointments remove their Google event', function () {
    Bus::fake();
    $barber = googleCalendarConnectedBarber();
    $customer = User::factory()->client()->create();
    $service = Service::factory()->create();
    $appointment = Appointment::create([
        'date' => '2027-07-01',
        'time' => '10:00',
        'status' => Status::Cancelled,
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'barber_id' => $barber->id,
    ]);
    $appointment->forceFill([
        'google_calendar_event_id' => 'google-event-to-delete',
        'google_calendar_user_id' => $barber->id,
    ])->saveQuietly();

    Http::fake([
        'www.googleapis.com/*' => Http::response(status: 204),
    ]);

    (new SyncAppointmentToGoogleCalendar($appointment->id))
        ->handle(app(GoogleCalendarService::class));

    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
        && str_ends_with($request->url(), '/events/google-event-to-delete'));

    expect($appointment->fresh()->google_calendar_event_id)->toBeNull();
});
