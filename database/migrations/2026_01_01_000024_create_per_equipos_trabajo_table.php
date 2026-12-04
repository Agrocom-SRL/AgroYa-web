<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `per_equipos_trabajo` — módulo PER. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('per_equipos_trabajo', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20);
            $table->string('nombre', 150)->nullable();
            $table->foreignId('base_id')->constrained('per_bases')->restrictOnDelete();
            $table->string('estado', 20)->default('activo');
            $table->date('desde');
            $table->date('hasta')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['base_id'], 'per_equipos_trabajo_base_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('codigo_activo', 20)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `codigo` END')->invisible();
            $table->unique(['codigo_activo'], 'per_equipos_trabajo_codigo_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}per_equipos_trabajo`
            ADD CONSTRAINT `{$p}per_equipos_trabajo_estado_check` CHECK (`estado` IN ('activo', 'inactivo')),
            ADD CONSTRAINT `{$p}per_equipos_trabajo_hasta_desde_check` CHECK (((hasta IS NULL) OR (hasta >= desde)))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('per_equipos_trabajo');
    }
};
