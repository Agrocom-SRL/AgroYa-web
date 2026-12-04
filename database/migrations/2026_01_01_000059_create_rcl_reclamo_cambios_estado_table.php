<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `rcl_reclamo_cambios_estado` — módulo RCL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rcl_reclamo_cambios_estado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reclamo_id')->constrained('rcl_reclamos')->restrictOnDelete();
            $table->string('estado_anterior', 12)->nullable();
            $table->string('estado_nuevo', 12);
            $table->unsignedBigInteger('actor_usuario_id')->nullable();
            $table->string('actor_rol', 14);
            $table->text('motivo')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['reclamo_id', 'id'], 'rcl_reclamo_cambios_estado_reclamo_id_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rcl_reclamo_cambios_estado');
    }
};
