<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0099 punto 7: las aceptaciones de términos/privacidad pasan a referenciar también la versión de
 * `leg_versiones` que se aceptó (`leg_versiones.id`), sin romper las filas existentes ni la columna `version`
 * (string) que ya tenían: `version_legal_id` nace nullable y las aceptaciones viejas, sembradas antes de este
 * módulo, se quedan en NULL — `documento`/`version` siguen siendo la fuente de verdad para ellas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_aceptaciones', function (Blueprint $table) {
            $table->unsignedBigInteger('version_legal_id')->nullable()->after('version');
            $table->index(['version_legal_id'], 'sec_aceptaciones_version_legal_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('sec_aceptaciones', function (Blueprint $table) {
            $table->dropIndex('sec_aceptaciones_version_legal_id_index');
            $table->dropColumn('version_legal_id');
        });
    }
};
