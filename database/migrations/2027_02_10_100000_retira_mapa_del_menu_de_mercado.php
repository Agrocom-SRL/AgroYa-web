<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retira el ítem "Mapa" del menú de Mercado (ADR 0080 descartado): el mapa ya existe en Inicio › Mapas
 * y duplicarlo bajo Mercado no tiene utilidad. Se usa soft delete (invariante 8) y se reordenan
 * los ítems posteriores de vuelta a su orden original.
 *
 * Idempotente: actualiza `deleted_at` del ítem `menu.solicitudes.items.mapa` si existe y no está borrado.
 * `down()` lo restaura.
 */
return new class extends Migration
{
    public function up(): void
    {
        $padre = DB::table('sec_menus')
            ->whereNull('padre_id')
            ->where('label', 'menu.solicitudes.label')
            ->whereNull('deleted_at')
            ->value('id');

        if ($padre === null) {
            return;
        }

        // Retira el mapa con soft delete
        DB::table('sec_menus')
            ->where('padre_id', $padre)
            ->where('label', 'menu.solicitudes.items.mapa')
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);

        // Reordena los ítems posteriores de vuelta a su orden original
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.metricas')->whereNull('deleted_at')->update(['orden' => 2]);
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.calificaciones')->whereNull('deleted_at')->update(['orden' => 4]);
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.sanciones')->whereNull('deleted_at')->update(['orden' => 6]);
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.cultivos')->whereNull('deleted_at')->update(['orden' => 5]);
    }

    public function down(): void
    {
        $padre = DB::table('sec_menus')
            ->whereNull('padre_id')
            ->where('label', 'menu.solicitudes.label')
            ->whereNull('deleted_at')
            ->value('id');

        if ($padre === null) {
            return;
        }

        // Restaura el mapa
        DB::table('sec_menus')
            ->where('padre_id', $padre)
            ->where('label', 'menu.solicitudes.items.mapa')
            ->whereNotNull('deleted_at')
            ->update(['deleted_at' => null, 'orden' => 2, 'updated_at' => now()]);

        // Reordena los ítems posteriores a su posición cuando el mapa estaba presente
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.metricas')->whereNull('deleted_at')->update(['orden' => 3]);
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.calificaciones')->whereNull('deleted_at')->update(['orden' => 5]);
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.sanciones')->whereNull('deleted_at')->update(['orden' => 7]);
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.cultivos')->whereNull('deleted_at')->update(['orden' => 6]);
    }
};
