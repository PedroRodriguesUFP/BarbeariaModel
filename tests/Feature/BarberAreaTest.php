<?php

use App\Enums\Status;
use App\Models\Appointment;
use App\Models\Review;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['nagerholidays.com/api/v4/Holidays/PT/*' => Http::response([], 200)]);
});

function barberAreaAppointment(User $barber, Service $service, array $attributes = []): Appointment
{
    return Appointment::create(array_merge([
        'date' => now()->toDateString(),
        'time' => '10:00',
        'customer_id' => User::factory()->client()->create()->id,
        'service_id' => $service->id,
        'barber_id' => $barber->id,
    ], $attributes));
}

function makeBarberWithService(): array
{
    $barber = User::factory()->barber()->create();
    $service = Service::factory()->create(['name' => 'Corte clássico']);
    $barber->services()->attach($service->id);
    $barber->workingHours()->create([
        'day_of_week' => now()->dayOfWeek,
        'start_time' => '00:00:00',
        'end_time' => '23:59:59',
    ]);

    return [$barber, $service];
}

test('barber dashboard shows today stats and the next appointment', function () {
    $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));
    [$barber, $service] = makeBarberWithService();
    barberAreaAppointment($barber, $service, [
        'date' => now()->toDateString(),
        'time' => '08:00',
        'status' => Status::Completed,
    ]);
    barberAreaAppointment($barber, $service, [
        'date' => now()->toDateString(),
        'time' => '10:00',
        'status' => Status::Pending,
    ]);
    barberAreaAppointment($barber, $service, [
        'date' => now()->addDay()->toDateString(),
        'time' => '11:00',
        'status' => Status::Confirmed,
    ]);

    $this->actingAs($barber)
        ->get(route('barber.dashboard'))
        ->assertOk()
        ->assertSee('Bom dia')
        ->assertSee('PRÓXIMO CLIENTE NA CADEIRA')
        ->assertSee('10:00')
        ->assertSee('Corte clássico')
        ->assertSee('2 marcações');
});

test('barber dashboard handles afternoon evening and an empty upcoming agenda', function () {
    [$barber] = makeBarberWithService();

    $this->travelTo(Carbon::parse('2026-12-07 15:00:00'));
    $this->actingAs($barber)->get(route('barber.dashboard'))->assertOk()->assertSee('Boa tarde');

    $this->travelTo(Carbon::parse('2026-12-07 21:00:00'));
    $this->actingAs($barber)->get(route('barber.dashboard'))
        ->assertOk()
        ->assertSee('Boa noite')
        ->assertSee('Sem próximas marcações agendadas.');
});

test('barber availability lists working hours blocks and sync failures', function () {
    [$barber] = makeBarberWithService();
    $barber->forceFill(['google_calendar_refresh_token' => 'refresh-token'])->save();
    $barber->workingHours()->create([
        'day_of_week' => 1,
        'start_time' => '09:00:00',
        'end_time' => '18:00:00',
    ]);
    ScheduleBlock::create([
        'user_id' => $barber->id,
        'date' => now()->addDay()->toDateString(),
        'start_time' => '12:00:00',
        'end_time' => '13:00:00',
        'all_day' => false,
        'reason' => 'Consulta',
    ]);
    $failedSync = barberAreaAppointment($barber, Service::factory()->create(), [
        'date' => now()->addDay()->toDateString(),
    ]);
    $failedSync->forceFill(['google_calendar_sync_error' => 'calendar unavailable'])->saveQuietly();
    $this->assertDatabaseHas('appointments', [
        'id' => $failedSync->id,
        'google_calendar_sync_error' => 'calendar unavailable',
    ]);

    $this->actingAs($barber)
        ->get(route('barber.availability'))
        ->assertOk()
        ->assertSee('09:00')
        ->assertSee('Consulta')
        ->assertSee('Tentar novamente');
});

test('barber can update active hours and remove disabled days', function () {
    [$barber] = makeBarberWithService();
    $barber->workingHours()->create([
        'day_of_week' => 1,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
    ]);
    $barber->workingHours()->create([
        'day_of_week' => 2,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
    ]);

    $this->actingAs($barber)
        ->put(route('barber.availability.hours'), [
            'days' => [
                1 => ['active' => '1', 'start_time' => '10:00', 'end_time' => '18:00'],
                2 => ['active' => '0'],
            ],
        ])
        ->assertRedirect(route('barber.availability'))
        ->assertSessionHas('success');

    expect($barber->workingHours()->where('day_of_week', 1)->value('start_time'))->toStartWith('10:00')
        ->and($barber->workingHours()->where('day_of_week', 2)->exists())->toBeFalse();
});

test('working hours validation rejects missing times invalid formats and reversed intervals', function () {
    [$barber] = makeBarberWithService();

    $this->actingAs($barber)
        ->put(route('barber.availability.hours'), [
            'days' => [
                1 => ['active' => '1', 'start_time' => '', 'end_time' => '18:00'],
                2 => ['active' => '1', 'start_time' => '18:00', 'end_time' => '09:00'],
                7 => ['active' => '1', 'start_time' => '09:00', 'end_time' => '18:00'],
            ],
        ])
        ->assertSessionHasErrors(['days.1.start_time', 'days.2.end_time', 'days']);

    expect($barber->workingHours()->where('day_of_week', 1)->exists())->toBeFalse();
});

test('barber can create full day and timed schedule blocks with PRG feedback', function () {
    [$barber] = makeBarberWithService();

    $this->actingAs($barber)
        ->post(route('barber.availability.blocks.store'), [
            'date' => now()->addDays(2)->toDateString(),
            'all_day' => '1',
            'reason' => 'Férias',
        ])
        ->assertRedirect(route('barber.availability'))
        ->assertSessionHas('success');

    expect(ScheduleBlock::where('user_id', $barber->id)->first()->all_day)->toBeTrue()
        ->and(ScheduleBlock::where('user_id', $barber->id)->first()->start_time)->toBe('00:00:00');

    $this->post(route('barber.availability.blocks.store'), [
        'date' => now()->addDays(3)->toDateString(),
        'start_time' => '12:00',
        'end_time' => '13:00',
        'reason' => '<script>alert(1)</script>',
    ])
        ->assertRedirect(route('barber.availability'))
        ->assertSessionHas('success');

    $this->actingAs($barber)
        ->get(route('barber.availability'))
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('schedule block validation rejects past dates and invalid intervals', function () {
    [$barber] = makeBarberWithService();

    $this->actingAs($barber)
        ->post(route('barber.availability.blocks.store'), [
            'date' => now()->subDay()->toDateString(),
            'start_time' => '14:00',
            'end_time' => '12:00',
        ])
        ->assertSessionHasErrors(['date', 'end_time']);

    expect(ScheduleBlock::where('user_id', $barber->id)->count())->toBe(0);
});

test('barber can delete their own block but cannot delete another barbers block', function () {
    $barber = User::factory()->barber()->create();
    $otherBarber = User::factory()->barber()->create();
    $block = ScheduleBlock::create([
        'user_id' => $barber->id,
        'date' => now()->addDay()->toDateString(),
        'start_time' => '00:00:00',
        'end_time' => '23:59:59',
        'all_day' => true,
        'reason' => 'Folga',
    ]);

    $this->actingAs($otherBarber)
        ->delete(route('barber.availability.blocks.destroy', $block))
        ->assertForbidden();

    $this->actingAs($barber)
        ->delete(route('barber.availability.blocks.destroy', $block))
        ->assertRedirect(route('barber.availability'))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('schedule_blocks', ['id' => $block->id]);
});

test('barber can view their services and review summary including the empty state', function () {
    [$barber, $service] = makeBarberWithService();
    $reviewer = User::factory()->client()->create(['name' => 'Ana Cliente']);
    Review::create([
        'reviewer_id' => $reviewer->id,
        'reviewable_type' => $barber->getMorphClass(),
        'reviewable_id' => $barber->id,
        'rating' => 5,
        'comment' => 'Excelente atendimento.',
    ]);
    Review::create([
        'reviewer_id' => $reviewer->id,
        'reviewable_type' => $barber->getMorphClass(),
        'reviewable_id' => $barber->id,
        'rating' => 3,
        'comment' => null,
    ]);

    $this->actingAs($barber)
        ->get(route('barber.services'))
        ->assertOk()
        ->assertSee('Corte clássico');

    $this->actingAs($barber)
        ->get(route('barber.reviews'))
        ->assertOk()
        ->assertSee('Ana Cliente')
        ->assertSee('4,0 / 5')
        ->assertSee('2');

    $barber->reviewsReceived()->delete();
    $this->actingAs($barber)
        ->get(route('barber.reviews'))
        ->assertOk()
        ->assertSee('Ainda não existem avaliações registadas');
});

test('clients and guests cannot use barber-only pages', function () {
    $barber = User::factory()->barber()->create();

    $this->get(route('barber.dashboard'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->client()->create())
        ->get(route('barber.dashboard'))
        ->assertForbidden();

    $this->actingAs($barber)
        ->put(route('barber.availability.hours'), ['days' => [1 => ['active' => '1']]])
        ->assertSessionHasErrors(['days.1.start_time', 'days.1.end_time']);
});
