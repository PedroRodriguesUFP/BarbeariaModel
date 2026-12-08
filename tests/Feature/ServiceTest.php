<?php

use App\Enums\Category;
use App\Models\Service;
use App\Models\User;

test('everyone can see the services list', function () {
    Service::factory()->create();

    $this->get(route('services.index'))->assertOk();
});

test('admin can create view edit and update services with PRG feedback', function () {
    $admin = User::factory()->admin()->create();
    $data = [
        'name' => 'Corte clássico',
        'description' => 'Corte tradicional.',
        'price' => 14,
        'duration_minutes' => 30,
        'category' => Category::Hair->value,
    ];

    $this->actingAs($admin)
        ->get(route('services.create'))
        ->assertOk();

    $this->post(route('services.store'), $data)
        ->assertRedirect(route('services.index'))
        ->assertSessionHas('success');

    $service = Service::where('name', 'Corte clássico')->firstOrFail();
    $this->get(route('services.show', $service))->assertOk()->assertSee('Corte clássico');
    $this->get(route('services.edit', $service))->assertOk();

    $this->put(route('services.update', $service), array_merge($data, [
        'name' => 'Corte clássico atualizado',
        'price' => 16,
    ]))
        ->assertRedirect(route('services.index'))
        ->assertSessionHas('success');

    expect($service->fresh()->name)->toBe('Corte clássico atualizado')
        ->and((float) $service->fresh()->price)->toBe(16.0);
});

test('service creation rejects invalid prices and non admins cannot use management routes', function () {
    $this->get(route('services.edit', Service::factory()->create()))
        ->assertRedirect(route('login'));

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('services.store'), [
            'name' => 'Serviço inválido',
            'price' => -5,
            'duration_minutes' => 0,
            'category' => 'unknown',
        ])
        ->assertSessionHasErrors(['price', 'duration_minutes', 'category']);

    $this->actingAs(User::factory()->client()->create())
        ->get(route('services.create'))
        ->assertForbidden();
});

test('services can be searched and filtered by barber', function () {
    $barberA = User::factory()->barber()->create();
    $barberB = User::factory()->barber()->create();
    $classicCut = Service::factory()->create(['name' => 'Corte clássico', 'price' => 12]);
    $premiumCut = Service::factory()->create(['name' => 'Corte premium', 'price' => 20]);
    $beard = Service::factory()->create(['name' => 'Barba à navalha', 'price' => 10]);

    $barberA->services()->attach([$classicCut->id, $beard->id]);
    $barberB->services()->attach($premiumCut->id);

    $this->get(route('services.index', [
        'q' => 'Corte',
        'barbeiro' => $barberA->id,
        'ordem' => 'preco',
    ]))
        ->assertOk()
        ->assertSee('Corte clássico')
        ->assertDontSee('Corte premium')
        ->assertDontSee('Barba à navalha');
});

test('service pagination retains the search and ordering parameters', function () {
    foreach (range(1, 16) as $index) {
        Service::factory()->create(['name' => sprintf('Serviço %02d', $index)]);
    }

    $this->get(route('services.index', ['q' => 'Serviço', 'ordem' => 'preco']))
        ->assertOk()
        ->assertSee('q=Servi%C3%A7o')
        ->assertSee('ordem=preco')
        ->assertSee('page=2');
});

test('guest does not see the service management buttons', function () {
    Service::factory()->create();

    $this->get(route('services.index'))
        ->assertOk()
        ->assertDontSee('Novo serviço')
        ->assertDontSee('Eliminar');
});

test('only the admin sees the service management buttons', function () {
    Service::factory()->create();

    $this->actingAs(User::factory()->client()->create())
        ->get(route('services.index'))
        ->assertDontSee('Novo serviço')
        ->assertDontSee('Eliminar');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('services.index'))
        ->assertSee('Novo serviço')
        ->assertSee('Eliminar');
});

test('client and barber cannot open the service edit page', function () {
    $service = Service::factory()->create();

    foreach ([User::factory()->client()->create(), User::factory()->barber()->create()] as $user) {
        $this->actingAs($user)
            ->get(route('services.edit', $service))
            ->assertForbidden();
    }
});

test('client cannot delete a service', function () {
    $service = Service::factory()->create();

    $this->actingAs(User::factory()->client()->create())
        ->delete(route('services.destroy', $service))
        ->assertForbidden();

    $this->assertDatabaseHas('services', ['id' => $service->id]);
});

test('admin can delete a service', function () {
    $service = Service::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('services.destroy', $service))
        ->assertRedirect(route('services.index'));

    $this->assertDatabaseMissing('services', ['id' => $service->id]);
});

test('service policy refuses client and barber, admin passes', function () {
    $service = Service::factory()->create();
    $client = User::factory()->client()->create();
    $barber = User::factory()->barber()->create();
    $admin = User::factory()->admin()->create();

    expect($client->can('create', Service::class))->toBeFalse();
    expect($barber->can('update', $service))->toBeFalse();
    expect($client->can('delete', $service))->toBeFalse();
    expect($admin->can('create', Service::class))->toBeTrue();
    expect($admin->can('update', $service))->toBeTrue();
});
