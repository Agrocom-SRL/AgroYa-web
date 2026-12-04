<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_reportes_tecnicos` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_reportes_tecnicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trabajo_id')->constrained('ope_trabajos')->restrictOnDelete();
            $table->dateTime('hora_inicio')->nullable();
            $table->dateTime('hora_fin')->nullable();
            $table->string('pdf_path')->nullable();
            $table->dateTime('generado_en');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['trabajo_id'], 'ope_reportes_tecnicos_trabajo_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_reportes_tecnicos');
    }
};
