<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_mensajes.oculto_en` (ADR 0047, punto 17): un administrador que resuelve un reporte con `contenido_ocultado` oculta el
 * mensaje o la foto. La fila se conserva (el reclamo y el reporte la referencian); el texto y el archivo dejan de entregarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('neg_mensajes', function (Blueprint $table) {
            $table->dateTime('oculto_en')->nullable()->after('leido_en');
        });
    }

    public function down(): void
    {
        Schema::table('neg_mensajes', function (Blueprint $table) {
            $table->dropColumn('oculto_en');
        });
    }
};
