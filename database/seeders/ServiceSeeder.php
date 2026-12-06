<?php

namespace Database\Seeders;

use App\Enums\Category;
use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        Service::create([
            'name' => 'Corte Clássico',
            'description' => 'Corte tradicional à tesoura ou máquina, com acabamento cuidado.',
            'price' => 12.00,
            'duration_minutes' => 30,
            'category' => Category::Hair,
        ]);

        Service::create([
            'name' => 'Barba à Navalha',
            'description' => 'Aparar, desenhar e finalizar a barba com toalha quente e navalha.',
            'price' => 10.00,
            'duration_minutes' => 30,
            'category' => Category::Beard,
        ]);

        Service::create([
            'name' => 'Corte + Barba',
            'description' => 'Corte de cabelo combinado com desenho e acabamento de barba.',
            'price' => 22.00,
            'duration_minutes' => 60,
            'category' => Category::HairAndBeard,
        ]);

        Service::create([
            'name' => 'Degradê',
            'description' => 'Corte com transição gradual e acabamento de precisão.',
            'price' => 16.00,
            'duration_minutes' => 35,
            'category' => Category::Fade,
        ]);

        Service::create([
            'name' => 'Coloração',
            'description' => 'Serviço de coloração capilar com consulta prévia.',
            'price' => 30.00,
            'duration_minutes' => 60,
            'category' => Category::Coloring,
        ]);
    }
}
