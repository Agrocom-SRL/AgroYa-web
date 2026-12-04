<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `per_equipo_accesorios` — módulo PER. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('per_equipo_accesorios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_trabajo_id')->constrained('per_equipos_trabajo')->restrictOnDelete();
            $table->foreignId('accesorio_id')->constrained('per_accesorios')->restrictOnDelete();
            $table->integer('cantidad')->default(1);
            $table->string('observacion')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['accesorio_id'], 'per_equipo_accesorios_accesorio_id_index');
            $table->index(['equipo_trabajo_id'], 'per_equipo_accesorios_equipo_trabajo_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('equipo_trabajo_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `equipo_trabajo_id` END')->invisible();
            $table->unsignedBigInteger('accesorio_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `accesorio_id` END')->invisible();
            $table->unique(['equipo_trabajo_id_activo', 'accesorio_id_activo'], 'per_equipo_accesorios_equipo_accesorio_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}per_equipo_accesorios`
            ADD CONSTRAINT `{$p}per_equipo_accesorios_cantidad_check` CHECK ((cantidad >= 1))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('per_equipo_accesorios');
    }
};
