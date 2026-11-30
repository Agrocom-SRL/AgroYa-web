<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Constancia de la declaración «Soy mayor de 18 años» del autorregistro (`tiendas-y-privacidad.md` 1.8, T17): la fecha y
 * hora en que la persona la hizo al crear su cuenta desde la app. Nula en las cuentas que existían antes y en las que
 * crea la oficina o el encargado de una empresa, que no pasan por esa declaración.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sec_user', 'mayoria_declarada_en')) {
            return;
        }

        Schema::table('sec_user', function (Blueprint $table) {
            $table->timestamp('mayoria_declarada_en')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sec_user', 'mayoria_declarada_en')) {
            return;
        }

        Schema::table('sec_user', function (Blueprint $table) {
            $table->dropColumn('mayoria_declarada_en');
        });
    }
};
