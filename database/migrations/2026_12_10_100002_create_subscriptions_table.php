<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Subscrições (RN-S06, RN-S07). Espelha BasedeDados/sql/01_schema.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            // Alvo da FK composta de appointments (subscription_id, customer_id).
            $table->unique(['id', 'user_id'], 'uq_subscriptions_id_user');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT ck_subscriptions_status CHECK (status IN ('pending_payment', 'active', 'suspended', 'cancelled', 'expired'))");
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT ck_subscriptions_dates CHECK (end_date IS NULL OR end_date >= start_date)');
            // RN-S07: no máximo uma subscrição "viva" por utilizador.
            DB::statement("CREATE UNIQUE INDEX uq_subscriptions_one_live_per_user ON subscriptions (user_id) WHERE status IN ('pending_payment', 'active', 'suspended')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
