<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `cal_restricciones` — módulo CAL (ADR 0058). Lo que el sistema PROPONE cuando una cuenta suma puntos de reincidencia:
 * suspensión de 14 días (6 a 8 puntos) o revisión del administrador (9 o más, o segunda suspensión). Es una propuesta: no
 * rige hasta que un administrador la confirma en `cal_restriccion_resoluciones`. La fila no se edita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_restricciones', function (Blueprint $table) {
            $table->id();
            $table->string('sujeto_tipo', 10);
            $table->unsignedBigInteger('cuenta_usuario_id');
            $table->unsignedBigInteger('cliente_id')->nullable();
            $table->unsignedBigInteger('proveedor_id')->nullable();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->string('nivel', 12);
            $table->unsignedSmallInteger('puntos');
            $table->text('motivo');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['cuenta_usuario_id', 'id'], 'cal_restricciones_cuenta_usuario_id_id_index');
        });

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement("ALTER TABLE `{$p}cal_restricciones` ADD CONSTRAINT `{$p}cal_restricciones_sujeto_tipo_check` CHECK (`sujeto_tipo` IN ('cliente', 'proveedor')), ADD CONSTRAINT `{$p}cal_restricciones_nivel_check` CHECK (`nivel` IN ('suspension', 'revision'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_restricciones');
    }
};
