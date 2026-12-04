<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_categorias_insumo` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_categorias_insumo', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('tipo_insumo', 10);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('nombre_activo', 80)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `nombre` END')->invisible();
            $table->unique(['nombre_activo'], 'ope_categorias_insumo_nombre_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_categorias_insumo`
            ADD CONSTRAINT `{$p}ope_categorias_insumo_tipo_insumo_check` CHECK (`tipo_insumo` IN ('solido', 'liquido'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_categorias_insumo');
    }
};
