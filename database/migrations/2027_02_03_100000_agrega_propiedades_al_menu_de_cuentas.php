<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas › Propiedades (ADR 0096, F7): crea el permiso `solicitudes.propiedad.ver`, lo otorga al rol
 * `administrador` (producción no vuelve a sembrar) y agrega el ítem «Propiedades» a `sec_menus`, en el
 * orden que dejó libre Proveedores al retirarse del menú (F5, `2027_02_01_100000_retira_proveedores_del_menu`).
 * `SecMenuSeeder` y `SeguridadSeeder` también lo siembran, para una base nueva. Idempotente; `down()` da de
 * baja el ítem (invariante 8, soft delete) y quita el permiso del rol y del catálogo.
 */
return new class extends Migration
{
    private const string CODIGO_PERMISO = 'solicitudes.propiedad.ver';

    private const string DESCRIPCION_PERMISO = 'Ver el listado y la ficha de las propiedades (terrenos) de los clientes, con sus fotos';

    private const string ETIQUETA_ITEM = 'menu.cuentas.items.propiedades';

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

        $padre = $this->cuentas();

        if ($padre === null) {
            return;
        }

        $existente = DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::ETIQUETA_ITEM)->first();

        if ($existente === null) {
            DB::table('sec_menus')->insert([
                'label' => self::ETIQUETA_ITEM,
                'icono' => 'landscape',
                'ruta' => 'panel.cuentas.propiedades.index',
                'padre_id' => $padre,
                'orden' => 3,
                'permiso_id' => $permisoId,
                'requiere_persona' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } elseif ($existente->deleted_at !== null) {
            // `down()` también limpia `permiso_id` (ver su comentario); se restaura junto con la fila.
            DB::table('sec_menus')->where('id', $existente->id)
                ->update(['deleted_at' => null, 'orden' => 3, 'permiso_id' => $permisoId, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $padre = $this->cuentas();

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

    private function cuentas(): ?int
    {
        $id = DB::table('sec_menus')->whereNull('padre_id')->where('label', 'menu.cuentas.label')->whereNull('deleted_at')->value('id');

        return $id === null ? null : (int) $id;
    }
};
