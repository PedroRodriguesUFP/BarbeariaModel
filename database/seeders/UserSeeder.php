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
        // 'role' não está no $fillable de User: atribui-se com changeRole()
        // depois de criar a conta, nunca por mass assignment.
        $admin = User::create([
            'name' => 'Gestor da Barbearia',
            'email' => 'admin@example.com',
            'phone' => '911111111',
            'password' => Hash::make('password'),
        ]);
        $admin->changeRole(UserRole::Admin);
        $admin->markEmailAsVerified();

        $client = User::create([
            'name' => 'Ana Costa',
            'email' => 'client@example.com',
            'phone' => '912345678',
            'password' => Hash::make('password'),
        ]);
        $client->changeRole(UserRole::Client);
        $client->markEmailAsVerified();

        $barber = User::create([
            'name' => 'Rui Martins',
            'email' => 'rui.martins@example.com',
            'phone' => '923456789',
            'bio' => 'Barbeiro especializado em cortes clássicos e degradês.',
            'password' => Hash::make('password'),
        ]);
        $barber->changeRole(UserRole::Barber);
        $barber->markEmailAsVerified();

        foreach ([
            ['name' => 'João Pereira', 'email' => 'joao.pereira@example.com', 'phone' => '934567890'],
            ['name' => 'Miguel Costa', 'email' => 'miguel.costa@example.com', 'phone' => '945678901'],
        ] as $barberData) {
            $additionalBarber = User::create([
                ...$barberData,
                'bio' => 'Barbeiro especializado em cuidado de barba e cabelo.',
                'password' => Hash::make('password'),
            ]);
            // 'role' não está no $fillable: tem de se atribuir com changeRole(),
            // tal como os outros utilizadores acima (sem isto, fica 'client').
            $additionalBarber->changeRole(UserRole::Barber);
            $additionalBarber->markEmailAsVerified();
        }
    }
}
