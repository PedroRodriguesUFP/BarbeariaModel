<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->index(['date', 'status'], 'appointments_date_status_index');
            $table->index(['barber_id', 'status'], 'appointments_barber_status_index');
            $table->index(['service_id', 'status'], 'appointments_service_status_index');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['status', 'paid_at'], 'payments_status_paid_at_index');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->index(['role', 'active'], 'users_role_active_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex('appointments_date_status_index');
            $table->dropIndex('appointments_barber_status_index');
            $table->dropIndex('appointments_service_status_index');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_status_paid_at_index');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_role_active_index');
        });
    }
};
