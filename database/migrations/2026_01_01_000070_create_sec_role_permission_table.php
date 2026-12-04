<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_role_permission` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_role_permission', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rol_id')->constrained('sec_role')->restrictOnDelete();
            $table->foreignId('permiso_id')->constrained('sec_permission')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['permiso_id'], 'sec_role_permission_permiso_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('rol_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `rol_id` END')->invisible();
            $table->unsignedBigInteger('permiso_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `permiso_id` END')->invisible();
            $table->unique(['rol_id_activo', 'permiso_id_activo'], 'sec_role_permission_rol_id_permiso_id_activo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_role_permission');
    }
};
