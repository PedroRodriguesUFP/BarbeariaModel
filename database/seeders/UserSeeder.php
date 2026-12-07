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
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'phone' => '911111111',
            'password' => Hash::make('password'),
        ]);
        $admin->changeRole(UserRole::Admin);
        $admin->markEmailAsVerified();

        $client = User::create([
            'name' => 'Client User',
            'email' => 'client@example.com',
            'phone' => '912345678',
            'password' => Hash::make('password'),
        ]);
        $client->changeRole(UserRole::Client);
        $client->markEmailAsVerified();

        $barber = User::create([
            'name' => 'Barber User',
            'email' => 'barber@example.com',
            'phone' => '923456789',
            'bio' => 'Professional barber with experience in classic and modern cuts.',
            'password' => Hash::make('password'),
        ]);
        $barber->changeRole(UserRole::Barber);
        $barber->markEmailAsVerified();
    }
}
