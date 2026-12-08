<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0058: la penalización lleva el tramo con que se rescindió, su peso en el promedio, sus puntos de reincidencia, la
 * causa y si es firme o provisional. La fila no se edita después: las resoluciones del administrador y las evidencias
 * viven en tablas aparte. Las penalizaciones que ya existían quedan con peso 1, 0 puntos y firmes: el promedio no cambia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cal_penalizaciones', function (Blueprint $table) {
            $table->string('tramo', 12)->default('sin_tramo');
            $table->unsignedTinyInteger('peso')->default(1);
            $table->unsignedTinyInteger('puntos')->default(0);
            $table->string('causa', 30)->default('propia');
            $table->string('estado', 12)->default('firme');
            $table->string('origen', 20)->default('rescision');
            $table->unsignedBigInteger('cuenta_usuario_id')->nullable();
            $table->dateTime('evidencia_hasta')->nullable();
            $table->index(['cuenta_usuario_id', 'created_at'], 'cal_penalizaciones_cuenta_usuario_id_created_at_index');
            $table->index(['estado', 'causa'], 'cal_penalizaciones_estado_causa_index');
        });

        DB::table('cal_penalizaciones')->whereNull('cuenta_usuario_id')->update(['cuenta_usuario_id' => DB::raw('autor_usuario_id')]);

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}cal_penalizaciones`
            ADD CONSTRAINT `{$p}cal_penalizaciones_tramo_check` CHECK (`tramo` IN ('sin_tramo', 'gracia', 'anticipada', 'cercana', 'iniciada')),
            ADD CONSTRAINT `{$p}cal_penalizaciones_causa_check` CHECK (`causa` IN ('propia', 'fuerza_mayor', 'incumplimiento_contraparte')),
            ADD CONSTRAINT `{$p}cal_penalizaciones_estado_check` CHECK (`estado` IN ('firme', 'provisional')),
            ADD CONSTRAINT `{$p}cal_penalizaciones_origen_check` CHECK (`origen` IN ('rescision', 'resolucion_admin'))
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}cal_penalizaciones` DROP CONSTRAINT `{$p}cal_penalizaciones_tramo_check`, DROP CONSTRAINT `{$p}cal_penalizaciones_causa_check`, DROP CONSTRAINT `{$p}cal_penalizaciones_estado_check`, DROP CONSTRAINT `{$p}cal_penalizaciones_origen_check`");
        }

        Schema::table('cal_penalizaciones', function (Blueprint $table) {
            $table->dropIndex('cal_penalizaciones_cuenta_usuario_id_created_at_index');
            $table->dropIndex('cal_penalizaciones_estado_causa_index');
            $table->dropColumn(['tramo', 'peso', 'puntos', 'causa', 'estado', 'origen', 'cuenta_usuario_id', 'evidencia_hasta']);
        });
    }
};
