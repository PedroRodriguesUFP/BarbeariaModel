<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planos de subscrição (RN-S01, RN-S02, D1, D2).
 * Espelha BasedeDados/sql/01_schema.sql (mesmos nomes e CHECK).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            // Preço do período de faturação (mensal ou anual). Nome igual ao SQL.
            $table->decimal('monthly_price', 8, 2);
            $table->unsignedInteger('cuts_per_month')->default(2);
            $table->string('billing_period', 10)->default('monthly');
            $table->unsignedSmallInteger('booking_window_days')->default(15);
            $table->boolean('allows_bulk_booking')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT ck_plans_price CHECK (monthly_price >= 0)');
            DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT ck_plans_cuts CHECK (cuts_per_month > 0)');
            DB::statement("ALTER TABLE subscription_plans ADD CONSTRAINT ck_plans_billing_period CHECK (billing_period IN ('monthly', 'yearly'))");
            DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT ck_plans_booking_window CHECK (booking_window_days >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
