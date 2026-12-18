<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0099, B. El horario de silencio de la cuenta vive en el servidor: hora de inicio y de fin en `America/La_Paz`, apagado por
 * defecto. Mientras rige no sale push; el aviso queda en la campana. Aditiva y reversible; sin CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ntf_preferencias_avisos', function (Blueprint $table) {
            $table->boolean('silencio_activo')->default(false)->after('general');
            $table->time('silencio_desde')->nullable()->after('silencio_activo');
            $table->time('silencio_hasta')->nullable()->after('silencio_desde');
        });
    }

    public function down(): void
    {
        Schema::table('ntf_preferencias_avisos', function (Blueprint $table) {
            $table->dropColumn(['silencio_activo', 'silencio_desde', 'silencio_hasta']);
        });
    }
};
