<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_codigos_verificacion` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_codigos_verificacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->cascadeOnDelete();
            $table->string('proposito', 30);
            $table->string('canal', 10);
            $table->string('destino_enmascarado', 60);
            $table->string('codigo_hash', 64);
            $table->smallInteger('intentos')->default(0);
            $table->dateTime('vence_en');
            $table->dateTime('usado_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['usuario_id', 'created_at'], 'sec_codigos_verificacion_usuario_id_created_at_index');
            $table->index(['usuario_id', 'proposito', 'usado_en'], 'sec_codigos_verificacion_usuario_proposito_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_codigos_verificacion');
    }
};
