<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Permiso de marcar el equipo Agrocom (ADR 0119) en una base ya sembrada: solo para el Administrador. */
return new class extends Migration
{
    private const PERMISOS = [
        'proveedores.operador.marcar_agrocom' => 'Marcar o quitar a un operador del equipo Agrocom',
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
