<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `man_drones` — módulo MAN. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('man_drones', function (Blueprint $table) {
            $table->id();
            $table->string('identificador_dron', 40);
            $table->string('numero_serie')->nullable();
            $table->string('chasis')->nullable();
            $table->string('version_software')->nullable();
            $table->string('region')->nullable();
            $table->string('serie_control')->nullable();
            $table->boolean('tiene_cargador_control')->default(false);
            $table->boolean('tiene_modem')->default(false);
            $table->boolean('tiene_maletin')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('identificador_dron_activo', 40)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `identificador_dron` END')->invisible();
            $table->unique(['identificador_dron_activo'], 'man_drones_identificador_dron_activo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('man_drones');
    }
};
