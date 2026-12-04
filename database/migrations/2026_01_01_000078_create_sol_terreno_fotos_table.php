<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_terreno_fotos` — módulo SOL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_terreno_fotos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('terreno_id')->constrained('sol_terrenos')->restrictOnDelete();
            $table->string('archivo');
            $table->string('hash', 64);
            $table->integer('bytes');
            $table->string('descripcion', 140)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['terreno_id', 'id'], 'sol_terreno_fotos_terreno_id_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_terreno_fotos');
    }
};
