<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;

class BarberSeeder extends Seeder
{
    public function run(): void
    {
        $barbers = User::where(
            'role',
            UserRole::Barber->value
        )->get();

        $serviceIds = Service::pluck('id');

        foreach ($barbers as $barber) {
            $barber->services()->sync($serviceIds);
        }
    }
}
