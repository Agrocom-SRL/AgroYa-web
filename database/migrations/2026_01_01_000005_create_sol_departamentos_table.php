<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_departamentos` — módulo SOL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_departamentos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 2);
            $table->string('nombre', 60);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['codigo'], 'sol_departamentos_codigo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_departamentos');
    }
};
