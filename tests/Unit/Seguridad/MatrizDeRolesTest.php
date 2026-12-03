<?php

use App\Dominios\Seguridad\Aplicacion\AsignarRolesUsuario;
use App\Dominios\Seguridad\Aplicacion\EliminarRol;
use App\Dominios\Seguridad\Aplicacion\GuardarRol;
use App\Dominios\Seguridad\Aplicacion\ListarRolesConPermisos;
use App\Dominios\Seguridad\Dominio\Excepciones\PermisoDenegado;
use App\Dominios\Seguridad\Dominio\Excepciones\RolProtegido;
use App\Dominios\Seguridad\Dominio\PermisosReservados;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Roles del panel (ADR 0046, punto 4; plan de cuentas, fase A1): `administrador` y
 * los que crea el usuario, una matriz por rol. Contra el esquema real (SQLite en memoria) y el
 * seeder y los casos de uso reales.
 */

uses(TestCase::class);

function matrizMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_user_table',
        'agrega_tipo_cuenta_a_sec_user',
        'create_sec_role_table',
        'create_sec_permission_table',
        'create_sec_role_permission_table',
        'create_sec_user_role_table',
        'create_sec_menu_table',
        'dos_roles_de_panel_y_ambito_de_roles_y_permisos',
    ]);
}

/** @return list<string> códigos de los permisos vivos del rol */
function matrizPermisosDe(string $rol): array
{
    return DB::table('sec_role_permission as rp')
        ->join('sec_permission as p', 'p.id', '=', 'rp.id_permission')
        ->join('sec_role as r', 'r.id', '=', 'rp.id_role')
        ->where('r.name', $rol)
        ->whereNull('rp.deleted_at')
        ->orderBy('p.code')
        ->pluck('p.code')
        ->all();
}

function matrizCuenta(string $username, array $roles, array $extra = []): int
{
    $ahora = now();
    $id = DB::table('sec_user')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => 'x', 'type' => TipoUsuario::Interno->value,
        'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora, ...$extra,
    ]);

    foreach ($roles as $rol) {
        $rolId = DB::table('sec_role')->where('name', $rol)->value('id')
            ?? DB::table('sec_role')->insertGetId(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
        DB::table('sec_user_role')->insert(['id_user' => $id, 'id_role' => $rolId, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }

    return $id;
}

test('el catálogo siembra solo el rol de panel administrador y deja los de app aparte', function () {
    matrizMundo();
    (new SeguridadSeeder)->run();

    expect(SecRole::query()->where('ambito', 'panel')->orderBy('name')->pluck('name')->all())->toBe(['administrador'])
        ->and(SecRole::query()->where('ambito', 'app')->orderBy('name')->pluck('name')->all())->toBe(['cliente', 'operador', 'proveedor']);
});

test('el administrador tiene todos los permisos del panel y ninguno de las apps', function () {
    matrizMundo();
    (new SeguridadSeeder)->run();

    $delPanel = DB::table('sec_permission')->whereNull('deleted_at')->where('ambito', 'panel')->orderBy('code')->pluck('code')->all();
    $deApp = DB::table('sec_permission')->whereNull('deleted_at')->where('ambito', 'app')->pluck('code')->all();

    expect(matrizPermisosDe('administrador'))->toBe($delPanel)
        ->and($deApp)->not->toBeEmpty()
        ->and(array_intersect(matrizPermisosDe('administrador'), $deApp))->toBe([]);
});

test('los permisos reservados existen en el catálogo y el administrador los tiene', function () {
    matrizMundo();
    (new SeguridadSeeder)->run();

    // `seguridad.verificacion.cargar` lo crea la fase de verificación (A6/A7); hasta entonces solo está en la lista.
    $sembrados = array_values(array_filter(
        PermisosReservados::SOLO_ADMINISTRADOR,
        fn (string $codigo): bool => $codigo !== 'seguridad.verificacion.cargar',
    ));

    expect(array_diff($sembrados, matrizPermisosDe('administrador')))->toBe([]);
});

test('sembrar de nuevo repone la matriz del administrador', function () {
    matrizMundo();
    (new SeguridadSeeder)->run();

    $permisoQuitado = DB::table('sec_permission')->where('code', 'reclamos.reclamo.ver')->value('id');
    $adminId = DB::table('sec_role')->where('name', 'administrador')->value('id');
    DB::table('sec_role_permission')->where('id_role', $adminId)->where('id_permission', $permisoQuitado)->update(['deleted_at' => now()]);

    (new SeguridadSeeder)->run();

    expect(matrizPermisosDe('administrador'))->toContain('reclamos.reclamo.ver');
});

test('los roles retirados se dan de baja con sus cuentas, que pasan a administrador', function () {
    matrizMundo();
    $ahora = now();

    foreach (['dueno', 'encargado_operaciones', 'jefe_campo', 'soporte', 'admin_plataforma'] as $rol) {
        DB::table('sec_role')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }

    $miguelo = matrizCuenta('miguelo', ['admin_plataforma']);
    $ana = matrizCuenta('ana', ['encargado_operaciones', 'jefe_campo']);
    $beto = matrizCuenta('beto', ['soporte']);
    $operador = matrizCuenta('rodrigo', ['operador']);

    (new SeguridadSeeder)->run();

    $rolesDe = fn (int $id): array => DB::table('sec_user_role as ur')->join('sec_role as r', 'r.id', '=', 'ur.id_role')
        ->where('ur.id_user', $id)->whereNull('ur.deleted_at')->orderBy('r.name')->pluck('r.name')->all();

    expect($rolesDe($miguelo))->toBe(['administrador'])
        ->and($rolesDe($ana))->toBe(['administrador'])
        ->and($rolesDe($beto))->toBe(['administrador'])
        ->and($rolesDe($operador))->toBe(['operador'])
        ->and(SecRole::query()->whereIn('name', ['dueno', 'encargado_operaciones', 'jefe_campo', 'soporte', 'admin_plataforma'])->count())->toBe(0)
        ->and(SecRole::withTrashed()->whereIn('name', ['dueno', 'soporte'])->count())->toBe(2);
});

test('la migración pasa las cuentas de panel a administrador, da de baja lógica los roles viejos y es reversible', function () {
    Esquema::migrar([
        'create_plt_bitacoras_table', 'create_sec_user_table', 'create_sec_role_table', 'create_sec_permission_table',
        'create_sec_role_permission_table', 'create_sec_user_role_table',
    ]);
    $ahora = now();

    foreach (['dueno', 'encargado_operaciones', 'piloto'] as $rol) {
        DB::table('sec_role')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }

    DB::table('sec_permission')->insert([
        ['code' => 'solicitudes.solicitud.ver', 'description' => 'x', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
        ['code' => 'calificaciones.calificacion.ver', 'description' => 'x', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
        ['code' => 'negociacion.oferta.cliente', 'description' => 'x', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);

    $dueno = matrizCuenta('dueno1', ['dueno']);
    $encargado = matrizCuenta('encargado1', ['encargado_operaciones']);
    $piloto = matrizCuenta('piloto1', ['piloto']);

    $migracion = require database_path('migrations/2026_12_10_100000_dos_roles_de_panel_y_ambito_de_roles_y_permisos.php');
    $migracion->up();

    $rolesDe = fn (int $id): array => DB::table('sec_user_role as ur')->join('sec_role as r', 'r.id', '=', 'ur.id_role')
        ->where('ur.id_user', $id)->whereNull('ur.deleted_at')->orderBy('r.name')->pluck('r.name')->all();

    expect($rolesDe($dueno))->toBe(['administrador'])
        ->and($rolesDe($encargado))->toBe(['administrador'])
        ->and($rolesDe($piloto))->toBe(['piloto'])
        ->and(DB::table('sec_role')->where('name', 'piloto')->value('ambito'))->toBe('app')
        ->and(DB::table('sec_permission')->where('code', 'negociacion.oferta.cliente')->value('ambito'))->toBe('app')
        ->and(DB::table('sec_role')->whereIn('name', ['dueno', 'encargado_operaciones'])->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('sec_role')->whereIn('name', ['dueno', 'encargado_operaciones'])->count())->toBe(2)
        ->and(matrizPermisosDe('administrador'))->toBe(['calificaciones.calificacion.ver', 'solicitudes.solicitud.ver']);

    $migracion->down();

    expect($rolesDe($dueno))->toBe(['dueno'])
        ->and($rolesDe($encargado))->toBe(['encargado_operaciones'])
        ->and($rolesDe($piloto))->toBe(['piloto'])
        ->and(DB::table('sec_role')->whereIn('name', ['dueno', 'encargado_operaciones'])->whereNull('deleted_at')->count())->toBe(2);
});

test('la pantalla de roles lista solo los roles del panel, el administrador primero, y no cuenta permisos de app', function () {
    matrizMundo();
    (new SeguridadSeeder)->run();

    $filas = app(ListarRolesConPermisos::class)->ejecutar();

    expect(array_map(fn (array $fila): string => $fila['rol']->name, $filas->items()))->toBe(['administrador'])
        ->and(app(ListarRolesConPermisos::class)->ejecutar('oper')->total())->toBe(0)
        ->and(app(ListarRolesConPermisos::class)->ejecutar(null, 'inactivo')->total())->toBe(0);
});

test('una cuenta de panel tiene un solo rol, del panel', function () {
    matrizMundo();
    (new SeguridadSeeder)->run();
    $administradorId = (int) DB::table('sec_role')->where('name', 'administrador')->value('id');
    $supervisorId = (int) DB::table('sec_role')->insertGetId(['name' => 'supervisor', 'description' => 'x', 'ambito' => 'panel', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    $operadorId = (int) DB::table('sec_role')->where('name', 'operador')->value('id');
    $actor = SecUser::query()->findOrFail(matrizCuenta('actor', ['administrador']));
    $asignar = app(AsignarRolesUsuario::class);

    $alta = fn (array $roles): SecUser => $asignar->ejecutar($actor, null, 'nuevo.'.uniqid(), null, 'secreto123', 'Nuevo', TipoUsuario::Interno, $roles, null);

    expect($alta([$supervisorId]))->toBeInstanceOf(SecUser::class)
        ->and(fn () => $alta([]))->toThrow(RolProtegido::class)
        ->and(fn () => $alta([$supervisorId, $administradorId]))->toThrow(RolProtegido::class)
        ->and(fn () => $alta([$operadorId]))->toThrow(RolProtegido::class);
});

test('asignar el rol administrador exige asignar_rol_administrador', function () {
    matrizMundo();
    (new SeguridadSeeder)->run();
    $administradorId = (int) DB::table('sec_role')->where('name', 'administrador')->value('id');
    $supervisorId = (int) DB::table('sec_role')->insertGetId(['name' => 'supervisor', 'description' => 'x', 'ambito' => 'panel', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);

    // Un supervisor al que se le marcó (indebidamente) crear usuarios pero no asignar_rol_administrador.
    $permisoCrear = DB::table('sec_permission')->where('code', 'seguridad.usuario.crear')->value('id');
    DB::table('sec_role_permission')->insert(['id_role' => $supervisorId, 'id_permission' => $permisoCrear, 'created_at' => now(), 'updated_at' => now()]);
    $operador = SecUser::query()->findOrFail(matrizCuenta('op', ['supervisor']));

    expect(fn () => app(AsignarRolesUsuario::class)->ejecutar($operador, null, 'nuevo.admin', null, 'secreto123', 'Nuevo', TipoUsuario::Interno, [$administradorId], null))
        ->toThrow(PermisoDenegado::class);

    expect(app(AsignarRolesUsuario::class)->ejecutar($operador, null, 'nuevo.op', null, 'secreto123', 'Nuevo', TipoUsuario::Interno, [$supervisorId], null))
        ->toBeInstanceOf(SecUser::class);
});

test('el administrador es el rol del sistema: solo se edita su descripción y no se elimina', function () {
    matrizMundo();
    (new SeguridadSeeder)->run();
    $actor = SecUser::query()->findOrFail(matrizCuenta('admin', ['administrador']));
    $administrador = SecRole::query()->where('name', 'administrador')->firstOrFail();
    $guardar = app(GuardarRol::class);

    expect($administrador->id)->toBe(PermisosReservados::ID_ROL_ADMINISTRADOR)
        ->and($administrador->esDelSistema())->toBeTrue()
        ->and(fn () => $guardar->ejecutar($actor, $administrador, 'jefe', 'Otro', true, null))->toThrow(RolProtegido::class)
        ->and(fn () => $guardar->ejecutar($actor, $administrador, 'administrador', 'Otro', false, null))->toThrow(RolProtegido::class)
        ->and(fn () => app(EliminarRol::class)->ejecutar($actor, $administrador, null))->toThrow(RolProtegido::class);

    $editado = $guardar->ejecutar($actor, $administrador, 'administrador', 'Quien administra todo.', true, null);

    expect($editado->description)->toBe('Quien administra todo.')
        ->and(SecRole::query()->whereKey($administrador->id)->exists())->toBeTrue();
});
