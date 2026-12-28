<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crea `solicitudes.solicitud.finalizar` (el administrador finaliza un trabajo que el operador no marcó como
 * terminado, ADR 0104) y lo otorga al rol `administrador`, porque producción no vuelve a sembrar.
 * `SeguridadSeeder` también lo siembra, para una base nueva. Idempotente: no toca los permisos de otros roles.
 */
return new class extends Migration
{
    private const array PERMISOS = [
        'solicitudes.solicitud.finalizar' => 'Finalizar desde el panel un trabajo que el operador no marcó como terminado, con motivo',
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
