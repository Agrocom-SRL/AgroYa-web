<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El catálogo de cultivos se organiza por uso del terreno: `cultivo` («Cultivos») o `pastura` («Pastos y potreros»).
 *
 * - `categoria`: no nula, por defecto `cultivo`, así que toda fila existente queda como cultivo.
 * - Los datos: «Pasto» y «Potrero» (sin distinguir mayúsculas), que el catálogo ya traía sin categoría, pasan a `pastura`.
 *
 * Aditiva y reversible; no borra datos. La tabla es pequeña (decenas de filas), por eso no lleva índice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_cultivos', function (Blueprint $table) {
            $table->string('categoria', 20)->default('cultivo')->after('nombre');
        });

        DB::table('sol_cultivos')
            ->whereRaw('lower(nombre) in (?, ?)', ['pasto', 'potrero'])
            ->update(['categoria' => 'pastura']);

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement("ALTER TABLE `{$p}sol_cultivos` ADD CONSTRAINT `{$p}sol_cultivos_categoria_check` CHECK (`categoria` IN ('cultivo', 'pastura'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}sol_cultivos` DROP CONSTRAINT `{$p}sol_cultivos_categoria_check`");
        }

        Schema::table('sol_cultivos', function (Blueprint $table) {
            $table->dropColumn('categoria');
        });
    }
};
