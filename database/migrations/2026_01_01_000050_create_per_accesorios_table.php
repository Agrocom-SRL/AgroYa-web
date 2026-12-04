<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `per_accesorios` — módulo PER. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('per_accesorios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->boolean('activo')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('nombre_activo', 80)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN LOWER(`nombre`) END')->invisible();
            $table->unique(['nombre_activo'], 'per_accesorios_nombre_activo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('per_accesorios');
    }
};
