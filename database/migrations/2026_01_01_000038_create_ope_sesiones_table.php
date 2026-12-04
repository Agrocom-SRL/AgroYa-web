<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_sesiones` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_sesiones', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('trabajo_id')->constrained('ope_trabajos')->restrictOnDelete();
            $table->smallInteger('secuencia');
            $table->foreignId('operador_id')->constrained('per_personas')->restrictOnDelete();
            $table->foreignId('auxiliar_id')->nullable()->constrained('per_personas')->restrictOnDelete();
            $table->decimal('hectareas_declaradas', 10, 2)->default(0);
            $table->string('estado', 20)->default('abierto');
            $table->dateTime('inicio');
            $table->dateTime('fin')->nullable();
            $table->string('motivo_cierre', 20)->nullable();
            $table->string('cierre_uuid_cliente', 36)->nullable();
            $table->foreignId('validado_por')->nullable()->constrained('per_personas')->restrictOnDelete();
            $table->dateTime('fecha_validacion')->nullable();
            $table->dateTime('anulada_en')->nullable();
            $table->decimal('litros_consumidos', 10, 2)->nullable();
            $table->foreignId('dron_id')->nullable()->constrained('ope_drones')->restrictOnDelete();
            $table->decimal('hectarea_inicial_acumulada', 10, 2)->nullable();
            $table->foreignId('captura_rc_id')->nullable()->constrained('ope_evidencias')->nullOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['auxiliar_id'], 'ope_sesiones_auxiliar_id_index');
            $table->index(['dron_id'], 'ope_sesiones_dron_id_index');
            $table->index(['operador_id'], 'ope_sesiones_operador_id_index');
            $table->index(['trabajo_id', 'secuencia'], 'ope_sesiones_trabajo_id_secuencia_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('cierre_uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `cierre_uuid_cliente` END')->invisible();
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['cierre_uuid_cliente_activo'], 'ope_sesiones_cierre_uuid_cliente_activo_unique');
            $table->unique(['uuid_cliente_activo'], 'ope_sesiones_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_sesiones`
            ADD CONSTRAINT `{$p}ope_sesiones_estado_check` CHECK (`estado` IN ('abierto', 'cerrado', 'validado')),
            ADD CONSTRAINT `{$p}ope_sesiones_hectarea_inicial_acumulada_check` CHECK (((hectarea_inicial_acumulada IS NULL) OR (hectarea_inicial_acumulada >= 0))),
            ADD CONSTRAINT `{$p}ope_sesiones_hectareas_declaradas_check` CHECK ((hectareas_declaradas >= 0)),
            ADD CONSTRAINT `{$p}ope_sesiones_litros_consumidos_check` CHECK (((litros_consumidos IS NULL) OR (litros_consumidos >= 0))),
            ADD CONSTRAINT `{$p}ope_sesiones_motivo_cierre_check` CHECK ((`motivo_cierre` IN ('completado', 'relevo_operador', 'cambio_dron', 'falla_equipo', 'clima', 'fin_jornada', 'otro'))),
            ADD CONSTRAINT `{$p}ope_sesiones_secuencia_check` CHECK ((secuencia >= 1))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_sesiones');
    }
};
