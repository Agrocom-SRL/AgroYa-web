<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crea `seguridad.sesion.ver` (sesiones de dispositivo, términos aceptados y estado de eliminación en la
 * ficha de una cuenta) y `seguridad.sesion.cerrar` (revocar una sesión, ADR 0096 F6) y los otorga al rol
 * `administrador`, porque producción no vuelve a sembrar. `SeguridadSeeder` también los siembra, para una
 * base nueva. Idempotente.
 */
return new class extends Migration
{
    private const array PERMISOS = [
        'seguridad.sesion.ver' => 'Ver las sesiones de dispositivo, los términos aceptados y el estado de eliminación de una cuenta de app',
        'seguridad.sesion.cerrar' => 'Cerrar una sesión activa de un usuario (revocación auditada)',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        $rolId = Schema::hasTable('sec_roles') ? DB::table('sec_roles')->where('name', 'administrador')->value('id') : null;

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

            if ($rolId !== null && Schema::hasTable('sec_rol_permisos')
                && ! DB::table('sec_rol_permisos')->where('rol_id', $rolId)->where('permiso_id', $permisoId)->whereNull('deleted_at')->exists()) {
                DB::table('sec_rol_permisos')->insert(['rol_id' => $rolId, 'permiso_id' => $permisoId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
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
