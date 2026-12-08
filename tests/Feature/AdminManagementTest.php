<?php

use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('admin can search and filter users by role and name', function () {
    $admin = User::factory()->admin()->create();
    $client = User::factory()->client()->create(['name' => 'Ana Costa']);
    User::factory()->barber()->create(['name' => 'Rui Martins']);

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['role' => UserRole::Client->value, 'q' => 'Ana']))
        ->assertOk()
        ->assertSee('Ana Costa')
        ->assertDontSee('Rui Martins');

    expect($client->role)->toBe(UserRole::Client);
});

test('admin can create update and delete users with PRG feedback', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.users.create'))
        ->assertOk();

    $this->post(route('admin.users.store'), [
        'name' => 'João Silva',
        'email' => 'joao@example.test',
        'phone' => '912345678',
        'password' => 'palavra-passe-forte',
        'password_confirmation' => 'palavra-passe-forte',
        'role' => UserRole::Barber->value,
    ])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('success');

    $createdUser = User::where('email', 'joao@example.test')->firstOrFail();
    expect($createdUser->role)->toBe(UserRole::Barber)
        ->and($createdUser->active)->toBeTrue()
        ->and($createdUser->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('palavra-passe-forte', $createdUser->password))->toBeTrue();

    $this->patch(route('admin.users.update', $createdUser), [
        'role' => UserRole::Client->value,
        'active' => false,
    ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($createdUser->fresh()->role)->toBe(UserRole::Client)
        ->and($createdUser->fresh()->active)->toBeFalse();

    $this->delete(route('admin.users.destroy', $createdUser))
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('users', ['id' => $createdUser->id]);
});

test('admin user management rejects invalid input and protects accounts with history', function () {
    $admin = User::factory()->admin()->create();
    $client = User::factory()->client()->create();

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['role' => 'admin; DROP TABLE users']))
        ->assertSessionHasErrors('role');

    $this->post(route('admin.users.store'), [
        'name' => 'Invalid User',
        'email' => $client->email,
        'password' => 'short',
        'password_confirmation' => 'mismatch',
        'role' => 'root',
    ])->assertSessionHasErrors(['email', 'password', 'role']);

    $appointment = Appointment::create([
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00',
        'customer_id' => $client->id,
        'service_id' => Service::factory()->create()->id,
        'barber_id' => User::factory()->barber()->create()->id,
    ]);

    $this->delete(route('admin.users.destroy', $client))
        ->assertRedirect()
        ->assertSessionHasErrors('user');

    $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);

    $this->patch(route('admin.users.update', $admin), ['active' => false])
        ->assertRedirect()
        ->assertSessionHasErrors('user');

    $this->delete(route('admin.users.destroy', $admin))
        ->assertRedirect()
        ->assertSessionHasErrors('user');
});

test('admin can create and edit barbers with services and default working hours', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();
    $secondService = Service::factory()->create();

    $this->actingAs($admin)
        ->get(route('admin.barbers.create'))
        ->assertOk();

    $this->post(route('admin.barbers.store'), [
        'name' => 'Rui Martins',
        'email' => 'rui@example.test',
        'phone' => '923456789',
        'bio' => 'Cortes clássicos e barba.',
        'password' => 'palavra-passe-forte',
        'password_confirmation' => 'palavra-passe-forte',
        'services' => [$service->id, $secondService->id],
        'default_hours' => true,
    ])
        ->assertRedirect(route('admin.barbers.index'))
        ->assertSessionHas('success');

    $barber = User::where('email', 'rui@example.test')->firstOrFail();
    expect($barber->role)->toBe(UserRole::Barber)
        ->and($barber->services()->count())->toBe(2)
        ->and($barber->workingHours()->count())->toBe(11);

    $this->get(route('admin.barbers.index'))
        ->assertOk()
        ->assertSee('Rui Martins');

    $this->get(route('admin.barbers.edit', $barber))->assertOk();

    $this->put(route('admin.barbers.update', $barber), [
        'name' => 'Rui Martins Atualizado',
        'email' => 'rui@example.test',
        'active' => false,
        'services' => [$secondService->id],
    ])
        ->assertRedirect(route('admin.barbers.index'))
        ->assertSessionHas('success');

    expect($barber->fresh()->name)->toBe('Rui Martins Atualizado')
        ->and($barber->fresh()->active)->toBeFalse()
        ->and($barber->fresh()->services()->pluck('services.id')->all())->toBe([$secondService->id]);
});

test('admin barber management validates input and refuses deleting history', function () {
    $admin = User::factory()->admin()->create();
    $existingBarber = User::factory()->barber()->create();
    $service = Service::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.barbers.store'), [
            'name' => 'Invalid Barber',
            'email' => $existingBarber->email,
            'password' => 'short',
            'password_confirmation' => 'different',
            'services' => [999999],
        ])
        ->assertSessionHasErrors(['email', 'password', 'services.0']);

    $this->put(route('admin.barbers.update', $existingBarber), [
        'name' => 'Rui',
        'email' => 'invalid-email',
        'password' => 'short',
        'password_confirmation' => 'nope',
    ])->assertSessionHasErrors(['email', 'password']);

    Appointment::create([
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00',
        'customer_id' => User::factory()->client()->create()->id,
        'service_id' => $service->id,
        'barber_id' => $existingBarber->id,
    ]);

    $this->delete(route('admin.barbers.destroy', $existingBarber))
        ->assertRedirect()
        ->assertSessionHasErrors('barber');

    $this->assertDatabaseHas('users', ['id' => $existingBarber->id]);
});

test('admin can delete an unused barber but cannot manage non barbers', function () {
    $admin = User::factory()->admin()->create();
    $barber = User::factory()->barber()->create();
    $client = User::factory()->client()->create();

    $this->actingAs($admin)
        ->delete(route('admin.barbers.destroy', $barber))
        ->assertRedirect(route('admin.barbers.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('users', ['id' => $barber->id]);

    $this->get(route('admin.barbers.edit', $client))->assertNotFound();
    $this->put(route('admin.barbers.update', $client), [
        'name' => 'Changed',
        'email' => $client->email,
    ])->assertNotFound();
    $this->delete(route('admin.barbers.destroy', $client))->assertNotFound();
});

test('guests and clients cannot enter admin management routes', function () {
    $barber = User::factory()->barber()->create();

    $this->get(route('admin.barbers.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->client()->create())
        ->get(route('admin.barbers.index'))
        ->assertForbidden();

    $this->actingAs(User::factory()->client()->create())
        ->get(route('admin.barbers.edit', $barber))
        ->assertForbidden();
});
