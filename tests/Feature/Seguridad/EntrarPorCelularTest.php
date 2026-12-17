<?php

use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * Entrar a una cuenta existente solo con el celular verificado (ADR 0086, etapa 2): con cuenta del tipo de la app se
 * gasta el token y se abre la sesión; sin cuenta, `404 sin_cuenta` sin gastarlo, para seguir al registro con el mismo.
 */

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    RateLimiter::for('sesion-por-celular', fn () => Limit::none());
    Cache::flush();
    config(['verificacion.celular.activo' => true]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_documentos_table',
        'agrega_versiones_a_prv_documentos',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
        'agrega_correo_a_sec_verificaciones_telefono',
        'agrega_correo_verificado_en_a_sec_usuarios',
        'agrega_datos_editados_en_a_sec_usuarios',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_eliminaciones', 'sec_tokens_dispositivo', 'prv_documentos', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles', 'sec_verificaciones_telefono'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** Una verificación confirmada para entrar: devuelve el token en claro. */
function tokenParaEntrar(string $app = 'cliente', string $telefono = '+59170012345', array $extra = []): string
{
    $token = Str::random(40);
    SecVerificacionDeTelefono::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'telefono' => $telefono,
        'app' => $app,
        'canal' => 'sms',
        'intentos' => 0,
        'codigo_hash' => str_repeat('a', 64),
        'vence_en' => now()->addMinutes(10),
        'verificada_en' => now(),
        'token_hash' => TokensDeVerificacionDeTelefono::hash($token),
        'token_vence_en' => now()->addMinutes(30),
    ], $extra));

    return $token;
}

/** Crea la cuenta por el registro por celular de la app, como lo haría la persona la primera vez. */
function cuentaPorCelular(string $app = 'cliente'): SecUser
{
    $ruta = $app === 'cliente' ? '/api/clientes/registro-por-celular' : '/api/proveedores/registro-por-celular';
    test()->postJson($ruta, [
        'token_de_verificacion' => tokenParaEntrar($app),
        'nombre' => 'Rosa',
        'apellido' => 'Condori',
        'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
    ])->assertCreated();

    return SecUser::query()->where('tipo_cuenta', $app)->firstOrFail();
}

function entrarPorCelular(string $token, array $extra = [])
{
    return test()->postJson('/api/sesion/por-celular', array_merge([
        'token_de_verificacion' => $token,
        'app' => 'cliente',
        'uuid_dispositivo' => (string) Str::uuid(),
        'nombre_dispositivo' => 'Moto G84',
    ], $extra));
}

function tokensSinGastar(): int
{
    return SecVerificacionDeTelefono::query()->whereNull('token_usado_en')->count();
}

it('abre la sesión de la cuenta de cliente existente con su token de dispositivo y gasta el token', function () {
    $usuario = cuentaPorCelular();
    $token = tokenParaEntrar();

    entrarPorCelular($token)
        ->assertOk()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('usuario.id', $usuario->id)
        ->assertJsonPath('rol.name', 'cliente')
        ->assertJsonPath('dispositivo.nombre_dispositivo', 'Moto G84')
        ->assertJsonPath('eliminacion', null)
        ->assertJsonPath('falta', ['correo'])
        ->assertJsonStructure(['token', 'token_type', 'usuario', 'rol', 'dispositivo', 'eliminacion', 'legal_pendiente', 'falta']);

    expect(tokensSinGastar())->toBe(0);
    entrarPorCelular($token)->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');
});

it('abre la sesión del proveedor con su rol, o pide el rol sin gastar el token si tiene varios', function () {
    $usuario = cuentaPorCelular('proveedor');
    $token = tokenParaEntrar('proveedor');
    $roles = DB::table('sec_usuario_roles')->where('usuario_id', $usuario->id)->count();

    if ($roles > 1) {
        entrarPorCelular($token, ['app' => 'operador'])->assertStatus(409)->assertJsonPath('codigo', 'rol_dispositivo_requerido');
        expect(tokensSinGastar())->toBe(1);
        $rolId = (int) DB::table('sec_roles')->where('name', 'proveedor')->value('id');
        entrarPorCelular($token, ['app' => 'operador', 'role_id' => $rolId])->assertOk()->assertJsonPath('rol.name', 'proveedor');
    } else {
        entrarPorCelular($token, ['app' => 'proveedor'])->assertOk()->assertJsonPath('rol.name', 'proveedor');
    }

    expect(tokensSinGastar())->toBe(0);
});

it('responde 404 sin_cuenta sin gastar el token, y el registro sigue con el mismo token', function () {
    $token = tokenParaEntrar();

    entrarPorCelular($token)->assertNotFound()->assertJsonPath('codigo', 'sin_cuenta');
    expect(tokensSinGastar())->toBe(1);

    test()->postJson('/api/clientes/registro-por-celular', [
        'token_de_verificacion' => $token,
        'nombre' => 'Rosa',
        'apellido' => 'Condori',
        'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
    ])->assertCreated();
});

it('no entra con un token de cliente a la cuenta de proveedor del mismo teléfono', function () {
    cuentaPorCelular('proveedor');

    entrarPorCelular(tokenParaEntrar())->assertNotFound()->assertJsonPath('codigo', 'sin_cuenta');
});

it('rechaza el token inexistente, de otra app, vencido o usado con el 422 del registro', function (string $caso) {
    cuentaPorCelular();
    $token = match ($caso) {
        'otra_app' => tokenParaEntrar('proveedor'),
        'vencido' => tokenParaEntrar('cliente', '+59170012345', ['token_vence_en' => now()->subMinute()]),
        'usado' => tokenParaEntrar('cliente', '+59170012345', ['token_usado_en' => now()]),
        default => 'no-existe-'.Str::random(20),
    };

    entrarPorCelular($token)->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');
    expect(DB::table('sec_tokens_dispositivo')->count())->toBe(1);
})->with(['inexistente', 'otra_app', 'vencido', 'usado']);

it('no abre sesión en una cuenta deshabilitada y no gasta el token', function () {
    $usuario = cuentaPorCelular();
    SecUser::query()->whereKey($usuario->id)->update(['state' => false]);

    entrarPorCelular(tokenParaEntrar())->assertForbidden()->assertJsonPath('codigo', 'cuenta_deshabilitada');
    expect(tokensSinGastar())->toBe(1);
});

it('entra a la única cuenta con el teléfono sin verificar y la deja verificada', function () {
    $usuario = cuentaPorCelular();
    SecUser::query()->whereKey($usuario->id)->update(['telefono_verificado_en' => null]);

    entrarPorCelular(tokenParaEntrar())->assertOk()->assertJsonPath('usuario.id', $usuario->id);
    expect(tokensSinGastar())->toBe(0)
        ->and(SecUser::query()->findOrFail($usuario->id)->telefono_verificado_en)->not->toBeNull();
});

it('entra a una cuenta en eliminación y avisa la eliminación vigente, como en cualquier sesión de la app', function () {
    $usuario = cuentaPorCelular();
    DB::table('sec_eliminaciones')->insert([
        'usuario_id' => $usuario->id,
        'tipo_cuenta' => 'cliente',
        'estado' => 'solicitada',
        'solicitada_en' => now(),
        'ejecutar_desde' => now()->addDays(30),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    entrarPorCelular(tokenParaEntrar())->assertOk()->assertJsonPath('eliminacion.estado', 'solicitada');
});

it('valida los campos y responde 503 con el acceso por celular apagado', function () {
    entrarPorCelular('x', ['app' => 'panel', 'uuid_dispositivo' => 'no'])->assertStatus(422)->assertJsonValidationErrors(['app', 'uuid_dispositivo']);

    config(['verificacion.celular.activo' => false]);
    entrarPorCelular(tokenParaEntrar())->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
    expect(tokensSinGastar())->toBe(1);
});

/** Una verificación por correo confirmada (ADR 0087): devuelve el token en claro. */
function tokenDeCorreo(string $app = 'cliente', string $correo = 'rosa@example.com'): string
{
    return tokenParaEntrar($app, '+59170012345', ['telefono' => null, 'correo' => $correo, 'canal' => 'correo']);
}

it('registra al cliente con el correo verificado y el celular dado sin verificar (ADR 0087)', function () {
    test()->postJson('/api/clientes/registro-por-celular', [
        'token_de_verificacion' => tokenDeCorreo(),
        'telefono' => '70099887',
        'nombre' => 'Rosa',
        'apellido' => 'Condori',
        'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
    ])->assertCreated();

    $usuario = SecUser::query()->where('tipo_cuenta', 'cliente')->firstOrFail();
    expect($usuario->email)->toBe('rosa@example.com')
        ->and($usuario->correo_verificado_en)->not->toBeNull()
        ->and($usuario->telefono)->toBe('+59170099887')
        ->and($usuario->telefono_verificado_en)->toBeNull();
});

it('registra con el celular verificado y el correo dado sin verificar, y entra luego por correo', function () {
    test()->postJson('/api/clientes/registro-por-celular', [
        'token_de_verificacion' => tokenParaEntrar(),
        'correo' => 'Rosa@Example.com',
        'nombre' => 'Rosa',
        'apellido' => 'Condori',
        'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
    ])->assertCreated();

    $usuario = SecUser::query()->where('tipo_cuenta', 'cliente')->firstOrFail();
    expect($usuario->email)->toBe('rosa@example.com')
        ->and($usuario->correo_verificado_en)->toBeNull()
        ->and($usuario->telefono_verificado_en)->not->toBeNull();

    entrarPorCelular(tokenDeCorreo())->assertOk()->assertJsonPath('usuario.id', $usuario->id)
        ->assertJsonPath('usuario.correo_verificado', true)->assertJsonPath('falta', []);
    expect($usuario->refresh()->correo_verificado_en)->not->toBeNull();
});

it('responde sin_cuenta a un correo sin cuenta del tipo de la app, sin gastar el token', function () {
    cuentaPorCelular();

    entrarPorCelular(tokenDeCorreo('cliente', 'otra@example.com'))->assertStatus(404)->assertJsonPath('codigo', 'sin_cuenta');
    expect(tokensSinGastar())->toBe(1);
});

it('no deja registrar un correo que ya tiene cuenta del mismo tipo', function () {
    cuentaPorCelular();
    SecUser::query()->where('tipo_cuenta', 'cliente')->update(['email' => 'rosa@example.com']);

    test()->postJson('/api/clientes/registro-por-celular', [
        'token_de_verificacion' => tokenDeCorreo(),
        'nombre' => 'Otra',
        'apellido' => 'Persona',
        'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
    ])->assertStatus(409);

    expect(SecUser::query()->where('tipo_cuenta', 'cliente')->count())->toBe(1);
});

it('la sesión vence por inactividad: cada uso corre el vencimiento (ADR 0087)', function () {
    config(['sanctum.inactividad_minutos' => 60 * 24 * 90]);
    cuentaPorCelular();
    $token = entrarPorCelular(tokenParaEntrar())->assertOk()->json('token');

    $this->travel(80)->days();
    $this->withToken($token)->getJson('/api/auth/sesion')->assertOk();

    $this->travel(80)->days();
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/auth/sesion')->assertOk();

    $this->travel(91)->days();
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/auth/sesion')->assertUnauthorized();
});
