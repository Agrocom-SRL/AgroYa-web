<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Permisos de vetar, eliminar y escribir (ADR 0116) en una base ya sembrada: solo para el Administrador. */
return new class extends Migration
{
    private const PERMISOS = [
        'seguridad.cuenta.vetar' => 'Vetar una cuenta de las apps y quitar o renovar el veto',
        'seguridad.cuenta.eliminar' => 'Eliminar desde el panel una cuenta inactiva de las apps',
        'seguridad.cuenta.escribir' => 'Escribirle a una cuenta de las apps por la campana y push',
    ];

    public function up(): void
    {
        $rolId = DB::table('sec_roles')->where('name', 'administrador')->value('id');

        foreach (self::PERMISOS as $codigo => $descripcion) {
            $permisoId = DB::table('sec_permisos')->where('code', $codigo)->value('id')
                ?? ($rolId === null ? null : DB::table('sec_permisos')->insertGetId([
                    'code' => $codigo, 'description' => $descripcion, 'ambito' => 'panel', 'state' => true, 'created_at' => now(), 'updated_at' => now(),
                ]));

            if ($rolId !== null && ! DB::table('sec_rol_permisos')->where('rol_id', $rolId)->where('permiso_id', $permisoId)->whereNull('deleted_at')->exists()) {
                DB::table('sec_rol_permisos')->insert(['rol_id' => $rolId, 'permiso_id' => $permisoId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('sec_permisos')->whereIn('code', array_keys(self::PERMISOS))->pluck('id');
        DB::table('sec_rol_permisos')->whereIn('permiso_id', $ids)->delete();
        DB::table('sec_permisos')->whereIn('id', $ids)->delete();
    }
};
