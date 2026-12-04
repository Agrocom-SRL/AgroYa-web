<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_alertas` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_alertas', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 30);
            $table->foreignId('trabajo_id')->nullable()->constrained('ope_trabajos')->restrictOnDelete();
            $table->foreignId('sesion_id')->nullable()->constrained('ope_sesiones')->restrictOnDelete();
            $table->foreignId('recarga_id')->nullable()->constrained('ope_recargas')->restrictOnDelete();
            $table->foreignId('condiciones_id')->nullable()->constrained('ope_condiciones')->restrictOnDelete();
            $table->foreignId('dron_id')->nullable()->constrained('ope_drones')->restrictOnDelete();
            $table->text('mensaje');
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('atendida_por')->nullable()->constrained('per_personas')->restrictOnDelete();
            $table->dateTime('atendida_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['estado', 'tipo'], 'ope_alertas_estado_tipo_index');
            $table->index(['sesion_id'], 'ope_alertas_sesion_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('recarga_id_bateria_caliente')->nullable()->virtualAs('CASE WHEN `tipo` = \'bateria_caliente\' AND `deleted_at` IS NULL THEN `recarga_id` END')->invisible();
            $table->unsignedBigInteger('condiciones_id_condiciones_forzadas')->nullable()->virtualAs('CASE WHEN `tipo` = \'condiciones_forzadas\' AND `deleted_at` IS NULL THEN `condiciones_id` END')->invisible();
            $table->unsignedBigInteger('dron_id_dron_sospechoso')->nullable()->virtualAs('CASE WHEN `tipo` = \'dron_sospechoso\' AND `deleted_at` IS NULL THEN `dron_id` END')->invisible();
            $table->unsignedBigInteger('trabajo_id_suma_excedida')->nullable()->virtualAs('CASE WHEN `tipo` = \'suma_excedida\' AND `deleted_at` IS NULL THEN `trabajo_id` END')->invisible();
            $table->unique(['recarga_id_bateria_caliente'], 'ope_alertas_recarga_id_bateria_caliente_unique');
            $table->unique(['condiciones_id_condiciones_forzadas'], 'ope_alertas_condiciones_id_condiciones_forzadas_unique');
            $table->unique(['dron_id_dron_sospechoso'], 'ope_alertas_dron_id_dron_sospechoso_unique');
            $table->unique(['trabajo_id_suma_excedida'], 'ope_alertas_trabajo_id_suma_excedida_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_alertas`
            ADD CONSTRAINT `{$p}ope_alertas_estado_check` CHECK (`estado` IN ('pendiente', 'atendida')),
            ADD CONSTRAINT `{$p}ope_alertas_tipo_check` CHECK (`tipo` IN ('bateria_caliente', 'dron_sospechoso', 'condiciones_forzadas', 'suma_excedida'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_alertas');
    }
};
