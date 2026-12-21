<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `GET /api/verificacion`, `POST /api/verificacion/documentos` y `DELETE /api/verificacion/documentos/{id}` (ADR
 * 0100, F-C) pasan a exigir `proveedores.documento.cargar` también a la cuenta de cliente (antes solo la exigían
 * `proveedor` y `operador`): la fachada única de `Verificacion\...\VerificacionController` gatea con un solo
 * permiso a las tres cuentas de app. `config/permisos_app.php` ya lo declara para `cliente`, pero una base ya
 * sembrada no vuelve a correr `SeguridadSeeder` en producción, así que esta migración otorga el permiso (ya
 * existente, usado por `proveedor` y `operador`) al rol `cliente` (ámbito `app`). Idempotente; `down()` retira
 * solo ese otorgamiento, sin tocar el permiso ni los otros roles.
 */
return new class extends Migration
{
    private const string ROL = 'cliente';

    private const string PERMISO = 'proveedores.documento.cargar';

    public function up(): void
    {
        if (! Schema::hasTable('sec_rol_permisos')) {
            return;
        }

        $rolId = DB::table('sec_roles')->where('name', self::ROL)->whereNull('deleted_at')->value('id');
        $permisoId = DB::table('sec_permisos')->where('code', self::PERMISO)->whereNull('deleted_at')->value('id');

        if ($rolId === null || $permisoId === null) {
            return;
        }

        $this->otorgarSiFalta((int) $rolId, (int) $permisoId);
    }

    public function down(): void
    {
        if (! Schema::hasTable('sec_rol_permisos')) {
            return;
        }

        $rolId = DB::table('sec_roles')->where('name', self::ROL)->whereNull('deleted_at')->value('id');
        $permisoId = DB::table('sec_permisos')->where('code', self::PERMISO)->whereNull('deleted_at')->value('id');

        if ($rolId === null || $permisoId === null) {
            return;
        }

        DB::table('sec_rol_permisos')
            ->where('rol_id', $rolId)
            ->where('permiso_id', $permisoId)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    private function otorgarSiFalta(int $rolId, int $permisoId): void
    {
        $yaVivo = DB::table('sec_rol_permisos')
            ->where('rol_id', $rolId)
            ->where('permiso_id', $permisoId)
            ->whereNull('deleted_at')
            ->exists();

        if ($yaVivo) {
            return;
        }

        $trasheado = DB::table('sec_rol_permisos')
            ->where('rol_id', $rolId)
            ->where('permiso_id', $permisoId)
            ->whereNotNull('deleted_at')
            ->first();

        if ($trasheado !== null) {
            DB::table('sec_rol_permisos')->where('id', $trasheado->id)->update(['deleted_at' => null, 'updated_at' => now()]);

            return;
        }

        DB::table('sec_rol_permisos')->insert([
            'rol_id' => $rolId,
            'permiso_id' => $permisoId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
