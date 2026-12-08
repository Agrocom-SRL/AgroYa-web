<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `cal_penalizacion_evidencias` — módulo CAL (ADR 0058). El texto que quien rescindió por fuerza mayor o por
 * incumplimiento de la contraparte sube en las 72 h siguientes. Solo lo ve el administrador. Cada evidencia es un
 * registro nuevo de quien la sube; no se edita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_penalizacion_evidencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penalizacion_id')->constrained('cal_penalizaciones')->restrictOnDelete();
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->text('texto');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['penalizacion_id', 'id'], 'cal_penalizacion_evidencias_penalizacion_id_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_penalizacion_evidencias');
    }
};
