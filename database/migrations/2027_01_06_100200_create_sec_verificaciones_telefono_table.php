<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_verificaciones_telefono` — módulo SEC. Verificación inversa por WhatsApp (ADR 0071): la persona envía un código
 * desde su número a la empresa y el webhook comprueba el remitente. Una fila nace antes de que exista la cuenta
 * (`usuario_id` nulo, registro) o para la cuenta que ya existe (`usuario_id`). Solo se guarda el hash del código y del
 * token; al limpiarla se anula el teléfono y el hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_verificaciones_telefono', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid');
            $table->foreignId('usuario_id')->nullable()->constrained('sec_usuarios')->cascadeOnDelete();
            $table->string('telefono', 20)->nullable();
            $table->string('codigo_hash', 64);
            $table->dateTime('vence_en');
            $table->dateTime('verificada_en')->nullable();
            $table->string('token_hash', 64)->nullable();
            $table->dateTime('token_vence_en')->nullable();
            $table->dateTime('token_entregado_en')->nullable();
            $table->dateTime('token_usado_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique('uuid', 'sec_verificaciones_telefono_uuid_unique');
            $table->index('codigo_hash', 'sec_verificaciones_telefono_codigo_hash_index');
            $table->index('token_hash', 'sec_verificaciones_telefono_token_hash_index');
            $table->index('vence_en', 'sec_verificaciones_telefono_vence_en_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_verificaciones_telefono');
    }
};
