<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_evidencias_equipo` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_evidencias_equipo', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('trabajo_id')->constrained('ope_trabajos')->restrictOnDelete();
            $table->decimal('horas_vuelo_dron', 6, 2);
            $table->foreignId('foto_control_id')->constrained('ope_evidencias')->restrictOnDelete();
            $table->foreignId('foto_ciclo_bateria_balanceo_id')->constrained('ope_evidencias', 'id', DB::getTablePrefix().'ope_evidencias_equipo_foto_ciclo_bateria_foreign')->restrictOnDelete();
            $table->foreignId('foto_dron_limpio_id')->constrained('ope_evidencias')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['trabajo_id'], 'ope_evidencias_equipo_trabajo_id_unique');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('foto_ciclo_bateria_balanceo_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `foto_ciclo_bateria_balanceo_id` END')->invisible();
            $table->unsignedBigInteger('foto_control_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `foto_control_id` END')->invisible();
            $table->unsignedBigInteger('foto_dron_limpio_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `foto_dron_limpio_id` END')->invisible();
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['foto_ciclo_bateria_balanceo_id_activo'], 'ope_evidencias_equipo_foto_ciclo_bateria_activo_unique');
            $table->unique(['foto_control_id_activo'], 'ope_evidencias_equipo_foto_control_id_activo_unique');
            $table->unique(['foto_dron_limpio_id_activo'], 'ope_evidencias_equipo_foto_dron_limpio_id_activo_unique');
            $table->unique(['uuid_cliente_activo'], 'ope_evidencias_equipo_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_evidencias_equipo`
            ADD CONSTRAINT `{$p}ope_evidencias_equipo_horas_vuelo_dron_check` CHECK ((horas_vuelo_dron >= 0))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_evidencias_equipo');
    }
};
