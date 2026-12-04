<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_incidencias` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_incidencias', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('sesion_id')->constrained('ope_sesiones')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->text('descripcion')->nullable();
            $table->dateTime('hora');
            $table->foreignId('evidencia_foto_id')->constrained('ope_evidencias')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['sesion_id'], 'ope_incidencias_sesion_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('evidencia_foto_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `evidencia_foto_id` END')->invisible();
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['evidencia_foto_id_activo'], 'ope_incidencias_evidencia_foto_id_activo_unique');
            $table->unique(['uuid_cliente_activo'], 'ope_incidencias_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_incidencias`
            ADD CONSTRAINT `{$p}ope_incidencias_tipo_check` CHECK (`tipo` IN ('caldo', 'esc', 'bateria', 'mecanica', 'clima', 'otro'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_incidencias');
    }
};
