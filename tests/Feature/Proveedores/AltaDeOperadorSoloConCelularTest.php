<?php

use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * Alta de un operador sin usuario ni contraseña (ADR 0086, enmienda del 2026-12-16): el titular de un proveedor tercero
 * lo registra con su celular, obligatorio; el operador queda `pendiente` y entra a su app con el código que llega a su
 * correo (`POST /api/sesion/por-celular`, ADR 0089). Un `username` o `password` que aún llegue se ignora.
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
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_prv_proveedores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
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

    foreach (['sec_eliminaciones', 'sec_tokens_dispositivo', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles', 'sec_verificaciones_telefono'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    // El permiso de la puerta (`proveedores.cuenta.gestionar`) se concede: aquí se prueba el alta, no la autorización.
    app()->instance(IdentidadOperarioToken::class, new class implements IdentidadOperarioToken
    {
        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function tienePermiso(Request $request, string $codigo): bool
        {
            return true;
        }
    });
});

/** Una verificación de correo ya confirmada para la app del proveedor (ADR 0089): devuelve el token en claro. */
function aocTokenDeVerificacion(string $correo): string
{
    $token = Str::random(40);
    SecVerificacionDeTelefono::query()->create([
        'uuid' => (string) Str::uuid(),
        'telefono' => null,
        'correo' => $correo,
        'app' => 'proveedor',
        'canal' => 'correo',
        'intentos' => 0,
        'codigo_hash' => str_repeat('a', 64),
        'vence_en' => now()->addMinutes(10),
        'verificada_en' => now(),
        'token_hash' => TokensDeVerificacionDeTelefono::hash($token),
        'token_vence_en' => now()->addMinutes(30),
    ]);

    return $token;
}

/**
 * El titular de un proveedor tercero, registrado por celular: devuelve el token de su dispositivo. Decisión
 * del dueño (2026-12-21, ADR 0101): el registro público ya no crea proveedores `tercero` — toda alta por
 * celular nace independiente — así que esta suite (que prueba a quien SUMA operadores a una empresa) ajusta
 * el tipo a mano, como quedaría una empresa dada de alta desde el panel: sin operador propio para el titular.
 */
function aocTitularTercero(): string
{
    $registro = test()->postJson('/api/proveedores/registro-por-celular', [
        'token_de_verificacion' => aocTokenDeVerificacion('rosa@example.com'),
        'telefono' => '+59170012345',
        'nombre' => 'Rosa',
        'apellido' => 'Condori',
        'documento_identidad' => ['numero' => '4455667'],
        'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
    ])->assertCreated();

    $titularId = (int) $registro->json('usuario.id');
    DB::table('prv_proveedores')->where('usuario_titular_id', $titularId)->update(['tipo' => 'tercero']);
    DB::table('prv_operadores')->where('usuario_id', $titularId)->delete();

    return (string) $registro->json('token');
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function aocOperador(array $cambios = []): array
{
    return [
        'nombre' => 'Carla Rojas',
        'email' => 'carla@example.com',
        'telefono' => '70099887',
        'mayor_de_edad' => true,
        ...$cambios,
    ];
}

it('rechaza el alta de un operador sin teléfono', function () {
    $token = aocTitularTercero();

    $operador = aocOperador();
    unset($operador['telefono']);

    test()->withToken($token)->postJson('/api/proveedores/operadores', $operador)
        ->assertStatus(422)
        ->assertJsonValidationErrors('telefono');

    expect(DB::table('prv_operadores')->count())->toBe(0);
});

it('rechaza un teléfono con un formato que el registro por celular no entiende', function () {
    $token = aocTitularTercero();

    test()->withToken($token)->postJson('/api/proveedores/operadores', aocOperador(['telefono' => '12']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('telefono');
});

it('rechaza con 409 cuenta_ya_registrada un teléfono que ya tiene una cuenta de proveedor', function () {
    $token = aocTitularTercero();

    test()->withToken($token)->postJson('/api/proveedores/operadores', aocOperador(['telefono' => '70012345']))
        ->assertStatus(409)
        ->assertJsonPath('codigo', 'cuenta_ya_registrada');
});

it('registra al operador pendiente, sin usuario ni contraseña, e ignora los que aún lleguen', function () {
    $token = aocTitularTercero();

    test()->withToken($token)->postJson('/api/proveedores/operadores', aocOperador(['username' => 'carla.rojas', 'password' => 'x']))
        ->assertCreated()
        ->assertJsonPath('operador.estado', 'pendiente');

    $cuenta = SecUser::query()->where('telefono', '+59170099887')->firstOrFail();
    expect($cuenta->username)->toBeNull()
        ->and($cuenta->getAttributes()['password'] ?? null)->toBeNull()
        ->and($cuenta->tipo_cuenta->value)->toBe('proveedor')
        ->and(DB::table('prv_operadores')->where('usuario_id', $cuenta->id)->value('estado'))->toBe('pendiente');
});

it('el operador registrado entra a su app con el código que llega a su correo', function () {
    $token = aocTitularTercero();
    test()->withToken($token)->postJson('/api/proveedores/operadores', aocOperador(['email' => 'carla@example.com']))->assertCreated();
    app('auth')->forgetGuards();

    test()->postJson('/api/sesion/por-celular', [
        'token_de_verificacion' => aocTokenDeVerificacion('carla@example.com'),
        'app' => 'operador',
        'uuid_dispositivo' => (string) Str::uuid(),
        'nombre_dispositivo' => 'Moto G84',
    ])
        ->assertOk()
        ->assertJsonPath('rol.name', 'operador');

    expect(SecUser::query()->where('telefono', '+59170099887')->value('correo_verificado_en'))->not->toBeNull();
});
