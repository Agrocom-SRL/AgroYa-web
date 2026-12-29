<?php

use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/* La migración que retira `proveedores.operador.crear` (ADR 0117): repetible, solo ese código y con vuelta atrás. */

uses(TestCase::class);

it('da de baja el permiso y sus otorgamientos sin tocar otros, se puede repetir y se revierte', function () {
    Esquema::migrar(['create_sec_roles_table', 'create_sec_permisos_table', 'create_sec_rol_permisos_table']);

    foreach (['sec_rol_permisos', 'sec_permisos', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $rol = DB::table('sec_roles')->insertGetId(['name' => 'administrador', 'description' => 'Administrador', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    $ids = [];

    foreach (['proveedores.operador.crear', 'proveedores.operador.ver'] as $codigo) {
        $ids[$codigo] = DB::table('sec_permisos')->insertGetId(['code' => $codigo, 'description' => $codigo, 'ambito' => 'panel', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sec_rol_permisos')->insert(['rol_id' => $rol, 'permiso_id' => $ids[$codigo], 'created_at' => now(), 'updated_at' => now()]);
    }

    $vivos = fn (): array => [
        DB::table('sec_permisos')->whereNull('deleted_at')->orderBy('code')->pluck('code')->all(),
        DB::table('sec_rol_permisos')->whereNull('deleted_at')->orderBy('permiso_id')->pluck('permiso_id')->map(static fn ($id): int => (int) $id)->all(),
    ];
    $migracion = require database_path('migrations/2027_02_26_100000_retira_el_permiso_de_registrar_operadores.php');

    $migracion->up();
    $migracion->up();

    expect($vivos())->toBe([['proveedores.operador.ver'], [$ids['proveedores.operador.ver']]]);

    $migracion->down();

    expect($vivos())->toBe([['proveedores.operador.crear', 'proveedores.operador.ver'], [$ids['proveedores.operador.crear'], $ids['proveedores.operador.ver']]]);
});
