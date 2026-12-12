<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reinstala o trigger RN05 a partir de BasedeDados/sql/07_triggers.sql
 * (bloco "TRIGGER 1"), agora com a exceção para confirmar/concluir:
 * mudar só o estado de uma marcação não cancelada já não volta a
 * verificar a subscrição (antes dava BQ002 se a subscrição tivesse
 * expirado ou sido suspensa entretanto). Teste SQL: S21a/S21b.
 *
 * CREATE OR REPLACE + DROP/CREATE TRIGGER: seguro de correr sobre a 100004.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $sql = file_get_contents(base_path('BasedeDados/sql/07_triggers.sql'));
        $end = $sql === false ? false : strpos($sql, '-- TRIGGER 2');

        if ($end === false) {
            throw new RuntimeException('BasedeDados/sql/07_triggers.sql: marcador "TRIGGER 2" nao encontrado.');
        }

        DB::unprepared(substr($sql, 0, $end));
    }

    public function down(): void
    {
        // Nada a desfazer: a versão anterior é reposta pela migration 100004 num migrate:fresh.
    }
};
