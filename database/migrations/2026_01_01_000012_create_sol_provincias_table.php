<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_provincias` — módulo SOL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_provincias', function (Blueprint $table) {
            $table->id();
            $table->string('departamento_codigo', 2);
            $table->string('codigo', 4);
            $table->string('nombre', 80);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->foreign('departamento_codigo', 'sol_provincias_departamento_codigo_foreign')->references('codigo')->on('sol_departamentos')->onDelete('restrict');
            $table->unique(['codigo'], 'sol_provincias_codigo_unique');
            $table->unique(['departamento_codigo', 'codigo'], 'sol_provincias_departamento_codigo_codigo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_provincias');
    }
};
