<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ADR 0109: texto libre opcional del cliente sobre las hectáreas de la solicitud. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->string('detalle_hectareas', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->dropColumn('detalle_hectareas');
        });
    }
};
