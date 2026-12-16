<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_verificaciones_telefono.correo` (ADR 0087): el destino de la verificación cuando el código va por correo (el
 * `telefono` queda nulo). El índice sirve al intervalo de reenvío y a la anulación del código previo por correo y app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_verificaciones_telefono', function (Blueprint $table) {
            $table->string('correo', 255)->nullable()->after('telefono');
            $table->index(['correo', 'app'], 'sec_verificaciones_telefono_correo_app_index');
        });
    }

    public function down(): void
    {
        Schema::table('sec_verificaciones_telefono', function (Blueprint $table) {
            $table->dropIndex('sec_verificaciones_telefono_correo_app_index');
            $table->dropColumn('correo');
        });
    }
};
