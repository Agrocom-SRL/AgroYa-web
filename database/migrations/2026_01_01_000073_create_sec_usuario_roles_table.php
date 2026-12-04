<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_usuario_roles` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_usuario_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->foreignId('rol_id')->constrained('sec_roles')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['rol_id'], 'sec_usuario_roles_rol_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('usuario_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `usuario_id` END')->invisible();
            $table->unsignedBigInteger('rol_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `rol_id` END')->invisible();
            $table->unique(['usuario_id_activo', 'rol_id_activo'], 'sec_usuario_roles_usuario_id_rol_id_activo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_usuario_roles');
    }
};
