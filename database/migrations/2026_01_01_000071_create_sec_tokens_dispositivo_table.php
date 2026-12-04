<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_tokens_dispositivo` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_tokens_dispositivo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->foreignId('rol_id')->constrained('sec_roles')->restrictOnDelete();
            $table->string('uuid_dispositivo', 36);
            $table->string('nombre_dispositivo', 80)->nullable();
            $table->string('token', 64);
            $table->text('abilities')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['token'], 'sec_tokens_dispositivo_token_unique');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('usuario_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `usuario_id` END')->invisible();
            $table->string('uuid_dispositivo_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_dispositivo` END')->invisible();
            $table->unique(['usuario_id_activo', 'uuid_dispositivo_activo'], 'sec_tokens_dispositivo_usuario_uuid_activo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_tokens_dispositivo');
    }
};
