<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Da de baja `proveedores.operador.crear`, que ya no abre ninguna ruta (ADR 0117), y sus otorgamientos, en una base ya
 * sembrada. Borrado lógico (invariante 8) y repetible: solo toca las filas vivas de ese código. `down()` devuelve el
 * permiso y los otorgamientos que dio de baja esta corrida, que comparten su fecha de baja.
 */
return new class extends Migration
{
    private const string CODIGO = 'proveedores.operador.crear';

    public function up(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        $permisoId = DB::table('sec_permisos')->where('code', self::CODIGO)->whereNull('deleted_at')->value('id');

        if ($permisoId === null) {
            return;
        }

        $ahora = now();

        DB::table('sec_rol_permisos')->where('permiso_id', $permisoId)->whereNull('deleted_at')->update(['deleted_at' => $ahora, 'updated_at' => $ahora]);
        DB::table('sec_permisos')->where('id', $permisoId)->update(['deleted_at' => $ahora, 'updated_at' => $ahora]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        $permiso = DB::table('sec_permisos')->where('code', self::CODIGO)->whereNotNull('deleted_at')->first(['id', 'deleted_at']);

        if ($permiso === null) {
            return;
        }

        DB::table('sec_rol_permisos')->where('permiso_id', $permiso->id)->where('deleted_at', $permiso->deleted_at)->update(['deleted_at' => null, 'updated_at' => now()]);
        DB::table('sec_permisos')->where('id', $permiso->id)->update(['deleted_at' => null, 'updated_at' => now()]);
    }
};
