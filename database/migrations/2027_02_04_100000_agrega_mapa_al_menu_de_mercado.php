<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mercado › Mapa (ADR 0080): agrega el ítem «Mapa» a `sec_menus` bajo Mercado, después de Solicitudes.
 * El permiso ya existe (`solicitudes.solicitud.ver`) y ya está asignado al rol administrador.
 * `SecMenuSeeder` también lo siembra, para una base nueva. Idempotente; `down()` da de baja el ítem
 * (invariante 8, soft delete) y reordena los ítems posteriores (metricas, calificaciones, sanciones, cultivos).
 */
return new class extends Migration
{
    private const string CODIGO_PERMISO = 'solicitudes.solicitud.ver';

    private const string ETIQUETA_ITEM = 'menu.solicitudes.items.mapa';

    public function up(): void
    {
        $padre = $this->mercado();

        if ($padre === null) {
            return;
        }

        $permisoId = Schema::hasTable('sec_permisos') ? DB::table('sec_permisos')->where('code', self::CODIGO_PERMISO)->value('id') : null;

        if ($permisoId === null) {
            return;
        }

        $existente = DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::ETIQUETA_ITEM)->first();

        if ($existente === null) {
            DB::table('sec_menus')->insert([
                'label' => self::ETIQUETA_ITEM,
                'icono' => 'map',
                'ruta' => 'panel.inicio.mapa.index',
                'padre_id' => $padre,
                'orden' => 2,
                'permiso_id' => $permisoId,
                'requiere_persona' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Reordena los ítems posteriores (metricas pasó de orden 2 a 3, calificaciones de 4 a 5, etc.)
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.metricas')->whereNull('deleted_at')->update(['orden' => 3]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.calificaciones')->whereNull('deleted_at')->update(['orden' => 5]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.sanciones')->whereNull('deleted_at')->update(['orden' => 7]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.cultivos')->whereNull('deleted_at')->update(['orden' => 6]);
        } elseif ($existente->deleted_at !== null) {
            DB::table('sec_menus')->where('id', $existente->id)
                ->update(['deleted_at' => null, 'orden' => 2, 'permiso_id' => $permisoId, 'updated_at' => now()]);

            // Reordena los ítems posteriores
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.metricas')->whereNull('deleted_at')->update(['orden' => 3]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.calificaciones')->whereNull('deleted_at')->update(['orden' => 5]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.sanciones')->whereNull('deleted_at')->update(['orden' => 7]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.cultivos')->whereNull('deleted_at')->update(['orden' => 6]);
        }
    }

    public function down(): void
    {
        $padre = $this->mercado();

        if ($padre !== null) {
            // Se da de baja el ítem (invariante 8, soft delete) y se reordena lo que sigue.
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::ETIQUETA_ITEM)->whereNull('deleted_at')
                ->update(['deleted_at' => now(), 'permiso_id' => null, 'updated_at' => now()]);

            // Reordena los ítems: metricas vuelve a orden 2, calificaciones a 4, etc.
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.metricas')->whereNull('deleted_at')->update(['orden' => 2]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.calificaciones')->whereNull('deleted_at')->update(['orden' => 4]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.sanciones')->whereNull('deleted_at')->update(['orden' => 6]);
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', 'menu.solicitudes.items.cultivos')->whereNull('deleted_at')->update(['orden' => 5]);
        }
    }

    private function mercado(): ?int
    {
        $id = DB::table('sec_menus')->whereNull('padre_id')->where('label', 'menu.solicitudes.label')->whereNull('deleted_at')->value('id');

        return $id === null ? null : (int) $id;
    }
};
