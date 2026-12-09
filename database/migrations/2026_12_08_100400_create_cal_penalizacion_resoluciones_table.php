<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `cal_penalizacion_resoluciones` — módulo CAL (ADR 0058). Lo que un administrador decide sobre una penalización
 * provisional: la exonera (deja de contar), la confirma (pasa a firme) o la traslada a la contraparte (prueba de
 * incumplimiento). Una sola resolución por penalización; la penalización original no se edita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_penalizacion_resoluciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penalizacion_id')->constrained('cal_penalizaciones')->restrictOnDelete();
            $table->string('decision', 12);
            $table->text('motivo');
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['penalizacion_id'], 'cal_penalizacion_resoluciones_penalizacion_id_unique');
        });

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement("ALTER TABLE `{$p}cal_penalizacion_resoluciones` ADD CONSTRAINT `{$p}cal_penalizacion_resoluciones_decision_check` CHECK (`decision` IN ('exonerada', 'confirmada', 'trasladada'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_penalizacion_resoluciones');
    }
};
