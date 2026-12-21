<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crea `seguridad.legal.ver` y `seguridad.legal.editar` (editor de documentos legales
 * versionados de Panel › Organización, ADR 0099 punto 7), los otorga al rol `administrador` y agrega el ítem
 * «Legal» al menú Sistema, porque producción no vuelve a sembrar. `SecMenuSeeder` también lo siembra, para una
 * base nueva. Idempotente. `down()` da de baja el ítem del menú antes de borrar los permisos: con el ítem
 * todavía apuntando a `seguridad.legal.ver` por `sec_menus.permiso_id` (RESTRICT), borrar el permiso primero
 * rompe la clave foránea.
 */
return new class extends Migration
{
    private const array PERMISOS = [
        'seguridad.legal.ver' => 'Ver los documentos legales versionados y su historial de versiones',
        'seguridad.legal.editar' => 'Crear un borrador de un documento legal y publicar una versión',
    ];

    private const string ETIQUETA_MENU = 'menu.sistema.items.legal';

    public function up(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        $rolId = Schema::hasTable('sec_roles') ? DB::table('sec_roles')->where('name', 'administrador')->value('id') : null;
        $idPorCode = [];

        foreach (self::PERMISOS as $code => $description) {
            $permisoId = DB::table('sec_permisos')->where('code', $code)->value('id');

            if ($permisoId === null) {
                $permisoId = DB::table('sec_permisos')->insertGetId([
                    'code' => $code,
                    'description' => $description,
                    'state' => true,
                    'ambito' => 'panel',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $idPorCode[$code] = $permisoId;

            if ($rolId !== null && Schema::hasTable('sec_rol_permisos')
                && ! DB::table('sec_rol_permisos')->where('rol_id', $rolId)->where('permiso_id', $permisoId)->whereNull('deleted_at')->exists()) {
                DB::table('sec_rol_permisos')->insert(['rol_id' => $rolId, 'permiso_id' => $permisoId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (! Schema::hasTable('sec_menus')) {
            return;
        }

        $padre = DB::table('sec_menus')->whereNull('padre_id')->where('label', 'menu.sistema.label')->whereNull('deleted_at')->value('id');

        if ($padre === null) {
            return;
        }

        $existente = DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::ETIQUETA_MENU)->first();

        if ($existente === null) {
            DB::table('sec_menus')->insert([
                'label' => self::ETIQUETA_MENU,
                'icono' => 'gavel',
                'ruta' => 'panel.organizacion.legal.index',
                'padre_id' => $padre,
                'orden' => 4,
                'permiso_id' => $idPorCode['seguridad.legal.ver'],
                'requiere_persona' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } elseif ($existente->deleted_at !== null) {
            DB::table('sec_menus')->where('id', $existente->id)->update(['deleted_at' => null, 'permiso_id' => $idPorCode['seguridad.legal.ver'], 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        if (Schema::hasTable('sec_menus')) {
            DB::table('sec_menus')->where('label', self::ETIQUETA_MENU)->delete();
        }

        foreach (array_keys(self::PERMISOS) as $code) {
            $permisoId = DB::table('sec_permisos')->where('code', $code)->value('id');

            if ($permisoId !== null) {
                DB::table('sec_rol_permisos')->where('permiso_id', $permisoId)->delete();
                DB::table('sec_permisos')->where('id', $permisoId)->delete();
            }
        }
    }
};
