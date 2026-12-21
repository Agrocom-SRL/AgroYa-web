<?php

use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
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
 * `POST /api/proveedores/operadores` está retirada (ADR 0101, decisión del dueño del 2026-12-21): el operador es
 * siempre la unidad y ya no nacen empresas (`tercero`) con varios operadores, tampoco sumándole uno nuevo desde la
 * app. La ruta sigue registrada (dentro del grupo autenticado) solo para responder `410 ruta_retirada` a una app
 * vieja que todavía la llame, en vez de un `404` sin explicación.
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

    // El permiso de la puerta (`proveedores.cuenta.gestionar`) se concede: aquí se prueba la retirada, no la autorización.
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
 * celular nace independiente — así que esta suite ajusta el tipo a mano, como quedaría una empresa de antes
 * de esta decisión: sin operador propio para el titular.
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

it('responde 410 ruta_retirada y no crea nada, aunque la app vieja mande un cuerpo completo', function () {
    $token = aocTitularTercero();

    test()->withToken($token)->postJson('/api/proveedores/operadores', [
        'nombre' => 'Carla Rojas',
        'email' => 'carla@example.com',
        'telefono' => '70099887',
        'mayor_de_edad' => true,
    ])
        ->assertStatus(410)
        ->assertJsonPath('codigo', 'ruta_retirada');

    expect(DB::table('prv_operadores')->count())->toBe(0)
        ->and(DB::table('sec_usuarios')->where('telefono', '+59170099887')->count())->toBe(0);
});

it('sin token responde 401 antes de llegar a la ruta retirada', function () {
    test()->postJson('/api/proveedores/operadores', [])->assertStatus(401);
});
