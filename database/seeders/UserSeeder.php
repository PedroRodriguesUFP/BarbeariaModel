<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::create([
            'name' => 'Gestor da Barbearia',
            'email' => 'admin@example.com',
            'phone' => '911111111',
            'password' => Hash::make('password'),
            'role' => UserRole::Admin->value,
        ]);
        $admin->markEmailAsVerified();

        $client = User::create([
            'name' => 'Ana Costa',
            'email' => 'client@example.com',
            'phone' => '912345678',
            'password' => Hash::make('password'),
            'role' => UserRole::Client->value,
        ]);
        $client->markEmailAsVerified();

        $barber = User::create([
            'name' => 'Rui Martins',
            'email' => 'rui.martins@example.com',
            'phone' => '923456789',
            'bio' => 'Barbeiro especializado em cortes clássicos e degradês.',
            'password' => Hash::make('password'),
            'role' => UserRole::Barber->value,
        ]);
        $barber->markEmailAsVerified();

        foreach ([
            ['name' => 'João Pereira', 'email' => 'joao.pereira@example.com', 'phone' => '934567890'],
            ['name' => 'Miguel Costa', 'email' => 'miguel.costa@example.com', 'phone' => '945678901'],
        ] as $barberData) {
            $additionalBarber = User::create([
                ...$barberData,
                'bio' => 'Barbeiro especializado em cuidado de barba e cabelo.',
                'password' => Hash::make('password'),
                'role' => UserRole::Barber->value,
            ]);
            $additionalBarber->markEmailAsVerified();
        }
    }
}
