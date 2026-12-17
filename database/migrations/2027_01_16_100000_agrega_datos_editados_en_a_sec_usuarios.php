<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_usuarios.datos_editados_en` (ADR 0088): cuándo la cuenta gastó su única edición directa de los datos personales; nulo
 * mientras le quede. Después, cada cambio es una solicitud que aprueba un administrador (`sec_solicitudes_cambio_datos`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->dateTime('datos_editados_en')->nullable()->after('correo_verificado_en');
        });
    }

    public function down(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->dropColumn('datos_editados_en');
        });
    }
};
