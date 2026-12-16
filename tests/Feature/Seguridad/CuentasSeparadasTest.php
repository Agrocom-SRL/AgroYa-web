<?php

use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioApp;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioInterno;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Cuentas separadas por app (ADR 0046, fase A2): `sec_usuarios.tipo_cuenta` vale `panel`,
 * `cliente` o `proveedor`. El panel autentica solo cuentas `panel`; el token de
 * dispositivo se emite solo a cuentas `cliente` o `proveedor`, y el login declara desde
 * qué app llega. Contra el esquema real (SQLite en memoria) y las rutas reales.
 */

beforeEach(function () {
    Cache::flush();

    Esquema::migrar([
        'create_sec_aceptaciones_table',
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
    ]);

    foreach (['sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();

    foreach (['cliente', 'proveedor', 'operador', 'piloto', 'administrador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
});

/** @param  list<string>  $roles */
function cuentaDeTipo(string $username, string $tipoCuenta, array $roles): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => $tipoCuenta, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    foreach ($roles as $rol) {
        DB::table('sec_usuario_roles')->insert([
            'usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
    }

    return SecUser::query()->findOrFail($id);
}

// --- Los modelos de cada guard ---------------------------------------------------------

it('el guard del panel solo carga cuentas de panel y el de las apps solo cuentas de app', function () {
    cuentaDeTipo('ana.panel', 'panel', ['administrador']);
    cuentaDeTipo('beto.cliente', 'cliente', ['cliente']);
    cuentaDeTipo('carla.proveedor', 'proveedor', ['proveedor']);

    expect(SecUsuarioInterno::query()->pluck('username')->all())->toBe(['ana.panel'])
        ->and(SecUsuarioApp::query()->orderBy('username')->pluck('username')->all())->toBe(['beto.cliente', 'carla.proveedor']);
});

it('una cuenta creada sin tipo no recibe token de dispositivo: nace de panel', function () {
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => 'Sin tipo', 'username' => 'sin.tipo', 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'state' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(SecUser::query()->findOrFail($id)->tipo_cuenta)->toBe(TipoCuenta::Panel);
});

// --- Sin usuario ni contraseña en las apps (ADR 0082, etapa 3) ---------------------------------

it('ya no existe el login con usuario y contraseña de las apps', function () {
    cuentaDeTipo('usuaria', 'cliente', ['cliente']);

    test()->postJson('/api/auth/token', ['username' => 'usuaria', 'password' => 'Clave1234', 'uuid_dispositivo' => '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31'])
        ->assertStatus(405);
    expect(SecTokenDispositivo::withTrashed()->count())->toBe(0);
});

it('el token de una cuenta de panel no autentica en la API, ni siquiera si alguien se lo emitiera', function () {
    $panel = cuentaDeTipo('ana.panel', 'panel', ['administrador']);
    $rolId = (int) DB::table('sec_roles')->where('name', 'administrador')->value('id');

    $emitido = app(EmitirTokenDispositivo::class)->ejecutar($panel, '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31', null, $rolId);

    comoDispositivo((string) $emitido->tokenPlano)->getJson('/api/auth/sesion')->assertUnauthorized();
});

it('el token de una cuenta de app sí autentica y la sesión devuelve su rol', function () {
    cuentaDeTipo('usuaria', 'cliente', ['cliente']);

    $token = SesionDeApp::token('usuaria');

    comoDispositivo($token)->getJson('/api/auth/sesion')->assertOk()->assertJsonPath('rol.name', 'cliente');
});

// --- Panel -------------------------------------------------------------------------------

it('el panel no deja entrar a una cuenta de app: mismo rechazo que una credencial inválida', function (string $tipo, string $rol) {
    cuentaDeTipo('usuaria', $tipo, [$rol]);

    $deApp = test()->postJson('/login', ['username' => 'usuaria', 'password' => 'Clave1234'])->assertStatus(422);
    $claveMala = test()->postJson('/login', ['username' => 'usuaria', 'password' => 'incorrecta'])->assertStatus(422);

    expect($deApp->json('errors.username'))->toBe($claveMala->json('errors.username'));
})->with([
    'cliente' => ['cliente', 'cliente'],
    'proveedor' => ['proveedor', 'proveedor'],
]);

// --- Registro de cuentas ------------------------------------------------------------------

it('registrar una cuenta fija su tipo, y el panel no se crea por el registro de apps', function () {
    $cuentas = app(RegistroCuentas::class);

    $cliente = $cuentas->crear('Rosa', 'rosa', null, 'Clave1234', TipoCuenta::Cliente, ['cliente']);
    $proveedor = $cuentas->crear('Luis', 'luis', null, 'Clave1234', TipoCuenta::Proveedor, ['proveedor', 'operador']);

    expect(SecUser::query()->findOrFail($cliente)->tipo_cuenta)->toBe(TipoCuenta::Cliente)
        ->and(SecUser::query()->findOrFail($proveedor)->tipo_cuenta)->toBe(TipoCuenta::Proveedor)
        ->and(fn () => $cuentas->crear('Ana', 'ana', null, 'Clave1234', TipoCuenta::Panel, ['administrador']))
        ->toThrow(InvalidArgumentException::class);
});

it('el tipo de app se normaliza: operador es proveedor y lo desconocido no es nada', function () {
    expect(TipoCuenta::dePedidoDeApp('operador'))->toBe(TipoCuenta::Proveedor)
        ->and(TipoCuenta::dePedidoDeApp(' Proveedor '))->toBe(TipoCuenta::Proveedor)
        ->and(TipoCuenta::dePedidoDeApp('cliente'))->toBe(TipoCuenta::Cliente)
        ->and(TipoCuenta::dePedidoDeApp('panel'))->toBeNull()
        ->and(TipoCuenta::dePedidoDeApp('otra'))->toBeNull();
});
