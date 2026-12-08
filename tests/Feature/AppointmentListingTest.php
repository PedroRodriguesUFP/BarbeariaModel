<?php

use App\Enums\Status;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

function listingAppointment(User $client, User $barber, array $extra = []): Appointment
{
    return Appointment::create(array_merge([
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00',
        'customer_id' => $client->id,
        'service_id' => Service::factory()->create()->id,
        'barber_id' => $barber->id,
    ], $extra));
}

test('admin can search appointments by customer name', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create();
    $ana = User::factory()->client()->create(['name' => 'Ana Silvestre']);
    $bruno = User::factory()->client()->create(['name' => 'Bruno Carvalhoso']);

    listingAppointment($ana, $barber);
    listingAppointment($bruno, $barber);

    $this->actingAs($admin)
        ->get(route('appointments.index', ['q' => 'Silvestre']))
        ->assertOk()
        ->assertSee('Ana Silvestre')
        ->assertDontSee('Bruno Carvalhoso');
});

test('appointment search treats SQL and HTML payloads as data and escapes rendered names', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create();
    $payload = '<script>alert(1)</script>';
    $client = User::factory()->client()->create(['name' => $payload]);
    listingAppointment($client, $barber);
    listingAppointment(User::factory()->client()->create(['name' => 'Outra pessoa']), $barber);

    $this->actingAs($admin)
        ->get(route('appointments.index', ['q' => "' OR 1=1 --"]))
        ->assertOk()
        ->assertDontSee('Outra pessoa');

    $this->get(route('appointments.index', ['q' => 'script']))
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee($payload, false);

    expect(User::count())->toBeGreaterThan(0);
});

test('appointments can be filtered by status', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create();
    $ana = User::factory()->client()->create(['name' => 'Ana Silvestre']);
    $bruno = User::factory()->client()->create(['name' => 'Bruno Carvalhoso']);

    listingAppointment($ana, $barber, ['status' => Status::Confirmed]);
    listingAppointment($bruno, $barber, ['status' => Status::Pending]);

    $this->actingAs($admin)
        ->get(route('appointments.index', ['estado' => Status::Confirmed->value]))
        ->assertSee('Ana Silvestre')
        ->assertDontSee('Bruno Carvalhoso');
});

test('appointments can be filtered by barber', function () {
    $admin = User::factory()->admin()->create();
    $barberA = User::factory()->barber()->create();
    $barberB = User::factory()->barber()->create();
    $ana = User::factory()->client()->create(['name' => 'Ana Silvestre']);
    $bruno = User::factory()->client()->create(['name' => 'Bruno Carvalhoso']);

    listingAppointment($ana, $barberA);
    listingAppointment($bruno, $barberB);

    $this->actingAs($admin)
        ->get(route('appointments.index', ['barbeiro' => $barberA->id]))
        ->assertSee('Ana Silvestre')
        ->assertDontSee('Bruno Carvalhoso');
});

test('appointments can be filtered by a date interval', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create();
    $inside = User::factory()->client()->create(['name' => 'Dentro do intervalo']);
    $before = User::factory()->client()->create(['name' => 'Antes do intervalo']);
    $after = User::factory()->client()->create(['name' => 'Depois do intervalo']);

    listingAppointment($inside, $barber, ['date' => now()->addDays(3)->toDateString()]);
    listingAppointment($before, $barber, ['date' => now()->addDay()->toDateString()]);
    listingAppointment($after, $barber, ['date' => now()->addDays(6)->toDateString()]);

    $this->actingAs($admin)
        ->get(route('appointments.index', [
            'data_inicio' => now()->addDays(2)->toDateString(),
            'data_fim' => now()->addDays(4)->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('Dentro do intervalo')
        ->assertDontSee('Antes do intervalo')
        ->assertDontSee('Depois do intervalo');
});

test('an unknown status or ordering is ignored instead of breaking the page', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create();
    $ana = User::factory()->client()->create(['name' => 'Ana Silvestre']);

    listingAppointment($ana, $barber);

    $this->actingAs($admin)
        ->get(route('appointments.index', ['estado' => 'inventado', 'ordem' => 'id; DROP TABLE users']))
        ->assertOk()
        ->assertSee('Ana Silvestre');

    expect(User::count())->toBeGreaterThan(0);
});

test('a client searching still only sees their own appointments', function () {
    $barber = User::factory()->barber()->create();
    $ana = User::factory()->client()->create(['name' => 'Ana Silvestre']);
    $bruno = User::factory()->client()->create(['name' => 'Bruno Silvestre']);

    listingAppointment($ana, $barber);
    listingAppointment($bruno, $barber);

    $this->actingAs($ana)
        ->get(route('appointments.index', ['q' => 'Silvestre']))
        ->assertSee('Ana Silvestre')
        ->assertDontSee('Bruno Silvestre');
});

test('pagination keeps the active filters in the page links', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create();
    $client = User::factory()->client()->create();

    foreach (range(1, 20) as $i) {
        listingAppointment($client, $barber, ['status' => Status::Pending]);
    }

    $this->actingAs($admin)
        ->get(route('appointments.index', ['estado' => Status::Pending->value]))
        ->assertOk()
        ->assertSee('Página 1 de 2')
        ->assertSee('estado=pending&page=2');
});

test('appointment listing eager loads relations and avoids per-row queries', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create();

    foreach (range(1, 5) as $index) {
        listingAppointment(
            User::factory()->client()->create(),
            $barber,
            ['time' => sprintf('%02d:00', 8 + $index)]
        );
    }

    $queries = 0;
    $recordQueries = false;
    DB::listen(function () use (&$queries, &$recordQueries): void {
        if ($recordQueries) {
            $queries++;
        }
    });

    $previousLazyLoading = Model::preventsLazyLoading();
    Model::preventLazyLoading(false);

    try {
        $recordQueries = true;
        $this->actingAs($admin)->get(route('appointments.index'))->assertOk();
        $recordQueries = false;
        $queriesWithEagerLoading = $queries;

        $queries = 0;
        $recordQueries = true;
        Appointment::query()->get()->each(function (Appointment $appointment): void {
            $appointment->customer;
            $appointment->barber;
            $appointment->service;
            $appointment->payments;
        });
        $recordQueries = false;
        $queriesWithoutEagerLoading = $queries;
    } finally {
        $recordQueries = false;
        Model::preventLazyLoading($previousLazyLoading);
    }

    expect($queriesWithEagerLoading)->toBeLessThan($queriesWithoutEagerLoading);
});

test('buttons are hidden when the policy does not allow the action', function () {
    $barber = User::factory()->barber()->create();
    $client = User::factory()->client()->create();

    $completed = listingAppointment($client, $barber, ['status' => Status::Completed]);
    $pending = listingAppointment($client, $barber, ['status' => Status::Pending]);

    $response = $this->actingAs($client)->get(route('appointments.index'));

    // Concluída: o cliente já não a pode editar. Pendente: pode.
    $response->assertDontSee(route('appointments.edit', $completed))
        ->assertSee(route('appointments.edit', $pending));
});

test('the url typed by hand is still refused even when the button is hidden', function () {
    $barber = User::factory()->barber()->create();
    $client = User::factory()->client()->create();

    $completed = listingAppointment($client, $barber, ['status' => Status::Completed]);

    $this->actingAs($client)
        ->get(route('appointments.edit', $completed))
        ->assertForbidden();
});
