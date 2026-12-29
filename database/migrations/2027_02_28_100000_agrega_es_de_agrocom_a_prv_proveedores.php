<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marca «equipo Agrocom» sobre una cuenta de operador (ADR 0119): la pone la oficina y ni la API ni las apps la muestran. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prv_proveedores', function (Blueprint $table) {
            $table->boolean('es_de_agrocom')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('prv_proveedores', function (Blueprint $table) {
            $table->dropColumn('es_de_agrocom');
        });
    }
};
