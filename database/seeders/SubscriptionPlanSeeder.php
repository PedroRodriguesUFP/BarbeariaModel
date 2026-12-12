<?php

namespace Database\Seeders;

use App\Enums\BillingPeriod;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * Planos de arranque (D6): mensal 25,00 € e anual 250,00 €, ambos com
 * 2 marcações por mês e qualquer barbeiro. Editáveis pelo admin.
 * Idempotente: pode correr mais do que uma vez.
 */
class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        SubscriptionPlan::updateOrCreate(
            ['name' => 'Plano Mensal'],
            [
                'description'         => 'Dois cortes por mês, com qualquer barbeiro.',
                'monthly_price'       => 25.00,
                'cuts_per_month'      => 2,
                'billing_period'      => BillingPeriod::Monthly->value,
                'booking_window_days' => 15,
                'allows_bulk_booking' => true,
                'active'              => true,
            ],
        );

        SubscriptionPlan::updateOrCreate(
            ['name' => 'Plano Anual'],
            [
                'description'         => 'Dois cortes por mês, faturados uma vez por ano.',
                'monthly_price'       => 250.00,
                'cuts_per_month'      => 2,
                'billing_period'      => BillingPeriod::Yearly->value,
                'booking_window_days' => 15,
                'allows_bulk_booking' => true,
                'active'              => true,
            ],
        );
    }
}
