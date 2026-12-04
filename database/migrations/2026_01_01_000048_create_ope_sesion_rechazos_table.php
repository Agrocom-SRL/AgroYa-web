<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_sesion_rechazos` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_sesion_rechazos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anula_a_id')->constrained('ope_sesiones')->restrictOnDelete();
            $table->string('motivo', 500);
            $table->foreignId('rechazado_por')->constrained('per_personas')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('anula_a_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `anula_a_id` END')->invisible();
            $table->unique(['anula_a_id_activo'], 'ope_sesion_rechazos_anula_a_id_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_sesion_rechazos`
            ADD CONSTRAINT `{$p}ope_sesion_rechazos_motivo_check` CHECK ((motivo <> ''))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_sesion_rechazos');
    }
};
