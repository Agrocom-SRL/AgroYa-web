<?php

use App\Dominios\Seguridad\Aplicacion\CrearAdministradorPlataforma;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\Excepciones\AdministradorYaExiste;
use App\Dominios\Seguridad\Dominio\Excepciones\CatalogoDeRolesIncompleto;
use App\Dominios\Seguridad\Dominio\Excepciones\UsuarioDuplicado;
use App\Dominios\Seguridad\Dominio\PermisosReservados;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * `CrearAdministradorPlataforma` (tarea de arranque: `php artisan agroya:crear-admin`)
 * — la alta de la PRIMERA cuenta de panel con el rol administrador en una instalación
 * donde `DatabaseSeeder` no siembra `AdminPlataformaSeeder` (producción). Contra el
 * esquema real (SQLite en memoria) y el catálogo real de `SeguridadSeeder`, sin actor
 * autenticado — es una operación de infraestructura, no una acción del panel.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
    ]);

    (new SeguridadSeeder)->run();
});

function capCrear(): CrearAdministradorPlataforma
{
    return app(CrearAdministradorPlataforma::class);
}

test('crea la cuenta de administrador cuando no hay ninguna, sin autor y con el rol del sistema', function () {
    expect(capCrear()->hayAdministradorActivo())->toBeFalse();

    $usuario = capCrear()->ejecutar(
        username: 'admin.plataforma',
        name: 'Admin Plataforma',
        password: 'ClaveSegura123',
        email: 'admin@agrocom.example',
        telefono: '+59170011122',
        permitirOtro: false,
    );

    $administradorId = (int) SecRole::query()->where('name', PermisosReservados::ROL_ADMINISTRADOR)->value('id');

    expect($usuario->tipo_cuenta)->toBe(TipoCuenta::Panel)
        ->and($usuario->type)->toBe(TipoUsuario::Interno)
        ->and($usuario->persona_id)->toBeNull()
        ->and($usuario->created_by)->toBeNull()
        ->and($usuario->updated_by)->toBeNull()
        ->and($usuario->idsDeRoles())->toBe([$administradorId])
        ->and(Hash::check('ClaveSegura123', $usuario->password))->toBeTrue()
        ->and(capCrear()->hayAdministradorActivo())->toBeTrue();
});

test('se niega si ya existe un administrador activo, salvo permitirOtro explícito', function () {
    capCrear()->ejecutar('primero', 'Primero', 'ClaveSegura123', null, null, false);

    expect(fn () => capCrear()->ejecutar('segundo', 'Segundo', 'ClaveSegura123', null, null, false))
        ->toThrow(AdministradorYaExiste::class);
    expect(SecUser::query()->where('username', 'segundo')->exists())->toBeFalse();

    $segundo = capCrear()->ejecutar('segundo', 'Segundo', 'ClaveSegura123', null, null, true);
    expect($segundo->idsDeRoles())->toBe([(int) SecRole::query()->where('name', 'administrador')->value('id')]);
});

test('username, correo o teléfono ya usados se traducen a UsuarioDuplicado', function () {
    capCrear()->ejecutar('admin1', 'Admin Uno', 'ClaveSegura123', 'admin1@agrocom.example', '+59170011122', false);

    expect(fn () => capCrear()->ejecutar('admin1', 'Otro', 'ClaveSegura123', null, null, true))
        ->toThrow(UsuarioDuplicado::class);
    expect(fn () => capCrear()->ejecutar('admin2', 'Otro', 'ClaveSegura123', 'admin1@agrocom.example', null, true))
        ->toThrow(UsuarioDuplicado::class);
    expect(fn () => capCrear()->ejecutar('admin3', 'Otro', 'ClaveSegura123', null, '+59170011122', true))
        ->toThrow(UsuarioDuplicado::class);

    expect(SecUser::query()->count())->toBe(1);
});

test('sin el rol administrador sembrado se rechaza con CatalogoDeRolesIncompleto', function () {
    SecRole::query()->where('name', PermisosReservados::ROL_ADMINISTRADOR)->delete();

    expect(fn () => capCrear()->ejecutar('admin.plataforma', 'Admin', 'ClaveSegura123', null, null, false))
        ->toThrow(CatalogoDeRolesIncompleto::class);
    expect(SecUser::query()->exists())->toBeFalse();
});

test('no guarda la contraseña en la bitácora', function () {
    $usuario = capCrear()->ejecutar('admin.plataforma', 'Admin Plataforma', 'ClaveSegura123', null, null, false);

    $bitacora = DB::table('plt_bitacoras')->where('tabla', 'sec_usuarios')->where('registro_id', $usuario->id)->get()
        ->map(fn ($fila) => ($fila->antes ?? '').($fila->despues ?? ''))->implode("\n");

    expect($bitacora)->not->toBeEmpty()
        ->and($bitacora)->not->toContain('ClaveSegura123')
        ->and($bitacora)->not->toContain('"password"');
});
