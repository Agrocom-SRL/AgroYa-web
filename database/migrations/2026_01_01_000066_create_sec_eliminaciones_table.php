<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_eliminaciones` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_eliminaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tipo_cuenta', 12);
            $table->string('origen', 10)->default('app');
            $table->string('estado', 12)->default('solicitada');
            $table->dateTime('solicitada_en');
            $table->dateTime('ejecutar_desde');
            $table->dateTime('ejecutada_en')->nullable();
            $table->dateTime('cancelada_en')->nullable();
            $table->string('motivo_posposicion')->nullable();
            $table->json('resumen')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['usuario_id', 'estado'], 'sec_eliminaciones_usuario_id_estado_index');
            $table->index(['estado', 'ejecutar_desde'], 'sec_eliminaciones_estado_ejecutar_desde_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_eliminaciones');
    }
};
