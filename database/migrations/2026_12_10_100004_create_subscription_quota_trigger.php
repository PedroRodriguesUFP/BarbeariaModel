<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trigger RN05 (quota mensal, janela D1, bloco D2) e fn_subscription_window_open.
 *
 * Uma só definição: o SQL vem de BasedeDados/sql/07_triggers.sql, apenas o
 * bloco "TRIGGER 1" (o trigger de reviews fica de fora porque o Laravel ainda
 * usa reviewable morph). Se esse ficheiro mudar, esta migration segue-o.
 */
return new class extends Migration
{
    private function quotaSql(): string
    {
        $sql = file_get_contents(base_path('BasedeDados/sql/07_triggers.sql'));

        $end = strpos($sql, '-- TRIGGER 2');
        if ($sql === false || $end === false) {
            throw new RuntimeException('BasedeDados/sql/07_triggers.sql: marcador "TRIGGER 2" nao encontrado.');
        }

        return substr($sql, 0, $end);
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared($this->quotaSql());
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_check_subscription_quota ON appointments');
        DB::unprepared('DROP FUNCTION IF EXISTS fn_check_subscription_quota()');
        DB::unprepared('DROP FUNCTION IF EXISTS fn_subscription_window_open(date, integer)');
    }
};
