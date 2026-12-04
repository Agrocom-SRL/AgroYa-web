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
            $table->foreignId('id_role')->constrained('sec_role')->restrictOnDelete();
            $table->foreignId('id_permission')->constrained('sec_permission')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['id_permission'], 'sec_role_permission_id_permission_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('id_role_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `id_role` END')->invisible();
            $table->unsignedBigInteger('id_permission_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `id_permission` END')->invisible();
            $table->unique(['id_role_activo', 'id_permission_activo'], 'sec_role_permission_id_role_id_permission_activo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_role_permission');
    }
};
