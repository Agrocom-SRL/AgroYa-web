<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0099, B. La solicitud trae la marca `amplia_a_otros_departamentos`: el cliente la abre a operadores de otros departamentos
 * y el aviso sale también a ellos. Falsa por defecto. Aditiva y reversible; sin CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->boolean('amplia_a_otros_departamentos')->default(false)->after('provincia_codigo');
        });
    }

    public function down(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->dropColumn('amplia_a_otros_departamentos');
        });
    }
};
