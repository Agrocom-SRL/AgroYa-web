<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** `cal_restriccion_apelaciones` — módulo CAL. La apelación que escribe la cuenta restringida, una por restricción (ADR 0058). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_restriccion_apelaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restriccion_id')->constrained('cal_restricciones')->restrictOnDelete();
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->text('texto');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['restriccion_id'], 'cal_restriccion_apelaciones_restriccion_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_restriccion_apelaciones');
    }
};
