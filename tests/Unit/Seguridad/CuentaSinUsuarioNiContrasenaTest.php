<?php

use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Cuentas de app sin usuario ni contraseña (ADR 0082, tarea A3). Panel y apps comparten
 * `sec_usuarios`: `username` y `password` admiten NULL en la base, las cuentas de app ya
 * no los necesitan y las de panel siguen autenticando con ambos.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
    ]);

    (new SeguridadSeeder)->run();
});

function registroDeCuentas(): RegistroCuentas
{
    return app(RegistroCuentas::class);
}

function crearCuentaSinUsuario(string $nombre, string $telefono, TipoCuenta $tipo = TipoCuenta::Cliente): int
{
    return registroDeCuentas()->crear($nombre, null, null, null, $tipo, [$tipo->value], $telefono);
}

test('crea una cuenta de app sin usuario ni contraseña y la lee con username nulo', function () {
    $id = crearCuentaSinUsuario('Ana Rojas', '+59171111111');

    $cuenta = SecUser::query()->findOrFail($id);

    expect($cuenta->username)->toBeNull()
        ->and($cuenta->getRawOriginal('password'))->toBeNull()
        ->and($cuenta->tipo_cuenta)->toBe(TipoCuenta::Cliente)
        ->and(app(LecturaCuentas::class)->porIds([$id])[$id]->username)->toBeNull();
});

test('dos cuentas con username nulo no chocan por el índice único de username activo', function () {
    $a = crearCuentaSinUsuario('Ana Rojas', '+59171111111');
    $b = crearCuentaSinUsuario('Beto Paz', '+59172222222');
    $c = crearCuentaSinUsuario('Cleo Vaca', '+59173333333', TipoCuenta::Proveedor);

    expect(SecUser::query()->whereIn('id', [$a, $b, $c])->count())->toBe(3);
});

test('la cuenta con usuario sigue funcionando y su username sigue siendo único', function () {
    $id = registroDeCuentas()->crear('Con Usuario', 'con.usuario', null, 'Clave1234', TipoCuenta::Cliente, ['cliente'], '+59174444444');

    expect(Hash::check('Clave1234', SecUser::query()->findOrFail($id)->password))->toBeTrue()
        ->and(app(LecturaCuentas::class)->idPorUsername('con.usuario'))->toBe($id);

    expect(fn () => registroDeCuentas()->crear('Otro', 'con.usuario', null, 'Clave1234', TipoCuenta::Proveedor, ['proveedor'], '+59175555555'))
        ->toThrow(CuentaDuplicada::class);
});

test('una cuenta sin contraseña no autentica por ningún camino de contraseña', function () {
    $id = crearCuentaSinUsuario('Ana Rojas', '+59171111111');
    $proveedor = Auth::createUserProvider('usuarios_app');
    $cuenta = $proveedor->retrieveById($id);

    expect($cuenta)->not->toBeNull();

    foreach (['', 'x', 'Clave1234', '0'] as $intento) {
        expect($proveedor->validateCredentials($cuenta, ['password' => $intento]))->toBeFalse();
    }

    // El login busca por username: ninguna cadena (ni vacía) encuentra una cuenta sin usuario.
    expect($proveedor->retrieveByCredentials(['username' => '']))->toBeNull()
        ->and(Hash::check('', (string) $cuenta->password))->toBeFalse();
});

test('una cuenta de panel sigue autenticando con usuario y contraseña', function () {
    $panel = SecUser::query()->forceCreate([
        'name' => 'Admin',
        'username' => 'admin.panel',
        'password' => Hash::make('ClaveSegura123'),
        'type' => 'interno',
        'tipo_cuenta' => TipoCuenta::Panel->value,
        'state' => true,
    ]);

    $proveedor = Auth::createUserProvider('usuarios_internos');
    $usuario = $proveedor->retrieveByCredentials(['username' => 'admin.panel']);

    expect($usuario?->id)->toBe($panel->id)
        ->and($proveedor->validateCredentials($usuario, ['password' => 'ClaveSegura123']))->toBeTrue()
        ->and($proveedor->validateCredentials($usuario, ['password' => 'mala']))->toBeFalse();

    expect(DB::table('sec_usuarios')->whereNull('username')->count())->toBe(0);
});

test('la fábrica crea cuentas por celular sin usuario ni contraseña y con teléfono verificado', function () {
    $a = SecUser::factory()->porCelular()->create(['name' => 'Ana']);
    $b = SecUser::factory()->porCelular(TipoCuenta::Proveedor)->create(['name' => 'Beto']);

    expect($a->username)->toBeNull()
        ->and($a->getRawOriginal('password'))->toBeNull()
        ->and($a->telefono_verificado_en)->not->toBeNull()
        ->and($a->telefono)->toStartWith('+591')
        ->and($b->tipo_cuenta)->toBe(TipoCuenta::Proveedor);
});

test('la fábrica conserva el estado explícito de cuenta con usuario y contraseña', function () {
    $cuenta = SecUser::factory()->conUsuarioYContrasena('antiguo.uno', 'Clave1234')->create();

    expect($cuenta->username)->toBe('antiguo.uno')
        ->and(Hash::check('Clave1234', $cuenta->password))->toBeTrue();
});
