<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR 0047 y 0099 §D: «Dar de baja todos mis trabajos» al pedir eliminar la cuenta registra una penalización
 * provisional con causa `baja_de_la_cuenta` (nunca la declara la persona). Amplía el CHECK de `cal_penalizaciones.causa`
 * para admitirla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}cal_penalizaciones`
            DROP CONSTRAINT `{$p}cal_penalizaciones_causa_check`,
            ADD CONSTRAINT `{$p}cal_penalizaciones_causa_check` CHECK (`causa` IN ('propia', 'fuerza_mayor', 'incumplimiento_contraparte', 'baja_de_la_cuenta'))
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}cal_penalizaciones`
            DROP CONSTRAINT `{$p}cal_penalizaciones_causa_check`,
            ADD CONSTRAINT `{$p}cal_penalizaciones_causa_check` CHECK (`causa` IN ('propia', 'fuerza_mayor', 'incumplimiento_contraparte'))
        SQL);
    }
};
