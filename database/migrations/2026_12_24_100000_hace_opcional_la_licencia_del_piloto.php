<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La licencia de piloto es opcional en el registro del proveedor independiente: `prv_pilotos.licencia_numero`,
 * `licencia_vence` y `categoria_habilitacion` admiten nulo. Van juntas: o los tres datos o ninguno (lo valida el
 * registro). Los pilotos que un encargado da de alta siguen enviándola.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prv_pilotos', function (Blueprint $table) {
            $table->string('licencia_numero', 40)->nullable()->change();
            $table->date('licencia_vence')->nullable()->change();
            $table->string('categoria_habilitacion', 40)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Las filas sin licencia no caben en columnas NOT NULL: se rellenan con un valor explícito antes de restaurar.
        DB::table('prv_pilotos')->whereNull('licencia_numero')->update(['licencia_numero' => '']);
        DB::table('prv_pilotos')->whereNull('licencia_vence')->update(['licencia_vence' => '1970-01-01']);
        DB::table('prv_pilotos')->whereNull('categoria_habilitacion')->update(['categoria_habilitacion' => '']);

        Schema::table('prv_pilotos', function (Blueprint $table) {
            $table->string('licencia_numero', 40)->nullable(false)->change();
            $table->date('licencia_vence')->nullable(false)->change();
            $table->string('categoria_habilitacion', 40)->nullable(false)->change();
        });
    }
};
