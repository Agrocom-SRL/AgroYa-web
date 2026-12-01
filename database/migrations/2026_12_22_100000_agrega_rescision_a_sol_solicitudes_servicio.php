<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La rescisión de un servicio adjudicado o en ejecución (ADR 0052): quién la pidió
 * (`rescindida_por`: `cliente` o `proveedor`), por qué y cuándo. La solicitud queda
 * `cancelada`, así que estos campos distinguen una rescisión (que se califica y
 * penaliza) de una cancelación común. Aditiva: todas nulas, sin tocar filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->string('rescindida_por', 10)->nullable();
            $table->text('motivo_rescision')->nullable();
            $table->dateTime('rescindida_en')->nullable();
        });

        // Solo pgsql: SQLite no soporta ADD CONSTRAINT (tests/Unit no migran).
        if (DB::getDriverName() === 'pgsql') {
            $prefijo = DB::getTablePrefix();
            $tabla = "{$prefijo}sol_solicitudes_servicio";

            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$tabla}_rescindida_por_chk CHECK (rescindida_por IS NULL OR rescindida_por IN ('cliente', 'proveedor'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $prefijo = DB::getTablePrefix();
            $tabla = "{$prefijo}sol_solicitudes_servicio";

            DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT IF EXISTS {$tabla}_rescindida_por_chk");
        }

        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->dropColumn(['rescindida_por', 'motivo_rescision', 'rescindida_en']);
        });
    }
};
