<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permiso y entrada de menú de las solicitudes preferentes (ADR 0120) en una base ya sembrada: solo para el Administrador.
 */
return new class extends Migration
{
    private const string CODIGO_PERMISO = 'negociacion.preferentes.gestionar';

    private const string DESCRIPCION_PERMISO = 'Ver y cambiar la configuración de las solicitudes preferentes';

    private const string ETIQUETA_ITEM = 'menu.sistema.items.preferentes';

    public function up(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        $permisoId = DB::table('sec_permisos')->where('code', self::CODIGO_PERMISO)->value('id');

        if ($permisoId === null) {
            $permisoId = DB::table('sec_permisos')->insertGetId([
                'code' => self::CODIGO_PERMISO,
                'description' => self::DESCRIPCION_PERMISO,
                'state' => true,
                'ambito' => 'panel',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $rolId = Schema::hasTable('sec_roles') ? DB::table('sec_roles')->where('name', 'administrador')->value('id') : null;

        if ($rolId !== null && Schema::hasTable('sec_rol_permisos')
            && ! DB::table('sec_rol_permisos')->where('rol_id', $rolId)->where('permiso_id', $permisoId)->whereNull('deleted_at')->exists()) {
            DB::table('sec_rol_permisos')->insert(['rol_id' => $rolId, 'permiso_id' => $permisoId, 'created_at' => now(), 'updated_at' => now()]);
        }

        $padre = $this->sistema();

        if ($padre === null) {
            return;
        }

        $existente = DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::ETIQUETA_ITEM)->first();

        if ($existente === null) {
            DB::table('sec_menus')->insert([
                'label' => self::ETIQUETA_ITEM,
                'icono' => 'star',
                'ruta' => 'panel.preferentes.index',
                'padre_id' => $padre,
                'orden' => 5,
                'permiso_id' => $permisoId,
                'requiere_persona' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } elseif ($existente->deleted_at !== null) {
            // `down()` también limpia `permiso_id` (ver su comentario); se restaura junto con la fila.
            DB::table('sec_menus')->where('id', $existente->id)
                ->update(['deleted_at' => null, 'orden' => 5, 'permiso_id' => $permisoId, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $padre = $this->sistema();

        if ($padre !== null) {
            // Se da de baja el ítem (invariante 8) y se libera su `permiso_id` ANTES de borrar el permiso:
            // la fila sigue existiendo (soft delete), así que el FK (`restrictOnDelete`) seguiría apuntando
            // al catálogo y el DELETE de `sec_permisos` fallaría por violar la integridad referencial.
            DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::ETIQUETA_ITEM)->whereNull('deleted_at')
                ->update(['deleted_at' => now(), 'permiso_id' => null, 'updated_at' => now()]);
        }

        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        $permisoId = DB::table('sec_permisos')->where('code', self::CODIGO_PERMISO)->value('id');

        if ($permisoId !== null) {
            DB::table('sec_rol_permisos')->where('permiso_id', $permisoId)->delete();
            DB::table('sec_permisos')->where('id', $permisoId)->delete();
        }
    }

    private function sistema(): ?int
    {
        $id = DB::table('sec_menus')->whereNull('padre_id')->where('label', 'menu.sistema.label')->whereNull('deleted_at')->value('id');

        return $id === null ? null : (int) $id;
    }
};
