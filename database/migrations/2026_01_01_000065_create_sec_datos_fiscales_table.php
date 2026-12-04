<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_datos_fiscales` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_datos_fiscales', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social_fiscal');
            $table->string('nit', 50);
            $table->string('domicilio_fiscal');
            $table->string('actividad_economica');
            $table->text('leyenda_pie')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_datos_fiscales');
    }
};
