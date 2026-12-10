<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Liga marcações e pagamentos às subscrições (RN-S08, RN-S09, D2).
 *
 * Dívida técnica (fora deste trabalho): payments.payer_id mantém-se aqui; o SQL
 * de referência já o removeu. Na compra de uma subscrição é preenchido com o
 * cliente. Ver BasedeDados/docs/fase2/04-alteracoes-laravel.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('subscription_id')->nullable()->after('service_id')
                ->constrained('subscriptions')->restrictOnDelete();
            // D2: marcada de uma vez (ignora a janela D1, nunca a quota).
            $table->boolean('booked_in_bulk')->default(false)->after('subscription_id');
            $table->index('subscription_id', 'idx_appointments_subscription');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('subscription_id')->nullable()->after('appointment_id')
                ->constrained('subscriptions')->restrictOnDelete();
            // Pagamento de subscrição não tem marcação.
            $table->unsignedBigInteger('appointment_id')->nullable()->change();
        });

        if (DB::getDriverName() === 'pgsql') {
            // Marcação coberta tem de ser do próprio titular da subscrição.
            DB::statement('ALTER TABLE appointments ADD CONSTRAINT fk_appointments_subscription_owner FOREIGN KEY (subscription_id, customer_id) REFERENCES subscriptions (id, user_id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE appointments ADD CONSTRAINT ck_appointments_subscription_needs_customer CHECK (subscription_id IS NULL OR customer_id IS NOT NULL)');
            // RN04/RN-S08: um pagamento tem exatamente uma origem.
            DB::statement('ALTER TABLE payments ADD CONSTRAINT ck_payments_single_origin CHECK (num_nonnulls(appointment_id, subscription_id) = 1)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS ck_payments_single_origin');
            DB::statement('ALTER TABLE appointments DROP CONSTRAINT IF EXISTS ck_appointments_subscription_needs_customer');
            DB::statement('ALTER TABLE appointments DROP CONSTRAINT IF EXISTS fk_appointments_subscription_owner');
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subscription_id');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('idx_appointments_subscription');
            $table->dropConstrainedForeignId('subscription_id');
            $table->dropColumn('booked_in_bulk');
        });
    }
};
