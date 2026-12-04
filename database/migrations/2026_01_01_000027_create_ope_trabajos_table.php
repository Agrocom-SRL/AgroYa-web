<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_trabajos` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_trabajos', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->decimal('hectareas_declaradas', 10, 2)->default(0);
            $table->string('estado', 20)->default('abierto');
            $table->dateTime('inicio');
            $table->dateTime('fin')->nullable();
            $table->string('cierre_uuid_cliente', 36)->nullable();
            $table->decimal('litros_sobrante', 10, 2)->nullable();
            $table->foreignId('imagen_campo_evidencia_id')->nullable()->constrained('ope_evidencias')->nullOnDelete();
            $table->foreignId('equipo_trabajo_id')->nullable()->constrained('per_equipos_trabajo')->restrictOnDelete();
            $table->string('turno', 20)->nullable();
            $table->time('turno_hora_inicio')->nullable();
            $table->time('turno_hora_fin')->nullable();
            $table->foreignId('solicitud_id')->nullable()->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['equipo_trabajo_id'], 'ope_trabajos_equipo_trabajo_id_index');
            $table->index(['solicitud_id', 'estado'], 'ope_trabajos_solicitud_id_estado_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('cierre_uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `cierre_uuid_cliente` END')->invisible();
            $table->unsignedBigInteger('imagen_campo_evidencia_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `imagen_campo_evidencia_id` END')->invisible();
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['cierre_uuid_cliente_activo'], 'ope_trabajos_cierre_uuid_cliente_activo_unique');
            $table->unique(['imagen_campo_evidencia_id_activo'], 'ope_trabajos_imagen_campo_evidencia_id_activo_unique');
            $table->unique(['uuid_cliente_activo'], 'ope_trabajos_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_trabajos`
            ADD CONSTRAINT `{$p}ope_trabajos_estado_check` CHECK (`estado` IN ('abierto', 'cerrado')),
            ADD CONSTRAINT `{$p}ope_trabajos_hectareas_declaradas_check` CHECK ((hectareas_declaradas >= 0)),
            ADD CONSTRAINT `{$p}ope_trabajos_litros_sobrante_check` CHECK (((litros_sobrante IS NULL) OR (litros_sobrante >= 0))),
            ADD CONSTRAINT `{$p}ope_trabajos_turno_check` CHECK (((turno IS NULL) OR `turno` IN ('manana', 'noche', 'todo_el_dia')))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_trabajos');
    }
};
