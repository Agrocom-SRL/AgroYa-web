<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quita `sec_datos_sitio.whatsapp_soporte`: el soporte se atiende por correo,
 * teléfono y desde las apps, y el sitio público y las páginas legales ya no
 * publican ese canal. El dato no es secreto ni se recupera: `down()` vuelve a
 * crear la columna vacía.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sec_datos_sitio', 'whatsapp_soporte')) {
            return;
        }

        Schema::table('sec_datos_sitio', function (Blueprint $table) {
            $table->dropColumn('whatsapp_soporte');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('sec_datos_sitio', 'whatsapp_soporte')) {
            return;
        }

        Schema::table('sec_datos_sitio', function (Blueprint $table) {
            $table->string('whatsapp_soporte', 50)->nullable()->after('id');
        });
    }
};
