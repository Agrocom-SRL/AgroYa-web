<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirAceptacionLegal;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Aceptación única de los términos y la privacidad (ADR 0108): la cuenta que creó la oficina acepta en su primer ingreso y
 * nunca más; la que se registró en la app no ve nada. Con la aceptación pendiente el servidor no deja publicar ni subir.
 */

const UUID_LEGAL = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    Cache::flush();
    Event::fake([ProveedorRegistrado::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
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
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_eliminaciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_usuario_preferencias', 'sec_tokens_dispositivo', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    DB::table('sec_roles')->insert(['name' => 'cliente', 'description' => 'cliente', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);

    Autorregistro::cliente(['email' => 'luis.antelo@correo.test', 'nombre' => 'Luis Antelo', 'username' => 'luis.antelo', 'password' => 'abcd', 'telefono' => '+59170012345']);
});

function entrarLegal(): string
{
    return SesionDeApp::token('luis.antelo', UUID_LEGAL);
}

/** Marca la cuenta como creada por la oficina: `created_by` trae al administrador que la cargó. */
function cuentaDeLaOficina(): void
{
    DB::table('sec_usuarios')->where('username', 'luis.antelo')->update(['created_by' => 999]);
}

/** @return array{terminos_version: string, privacidad_version: string} */
function versionesVigentes(): array
{
    return [
        'terminos_version' => (string) config('legal.documentos.terminos.version'),
        'privacidad_version' => (string) config('legal.documentos.privacidad.version'),
    ];
}

it('quien se registró en la app no tiene nada pendiente, ni siquiera sin filas guardadas', function () {
    $token = entrarLegal();

    expect(comoDispositivo($token)->getJson('/api/auth/sesion')->assertOk()->json())->toHaveKey('legal_pendiente', null)
        ->and(comoDispositivo($token)->postJson('/api/auth/renovar')->assertCreated()->json('legal_pendiente'))->toBeNull();
});

it('la cuenta de la oficina recibe los dos documentos vigentes en la sesión', function () {
    cuentaDeLaOficina();

    comoDispositivo(entrarLegal())->getJson('/api/auth/sesion')->assertOk()
        ->assertJsonPath('legal_pendiente.terminos.version', config('legal.documentos.terminos.version'))
        ->assertJsonPath('legal_pendiente.privacidad.version', config('legal.documentos.privacidad.version'));
});

it('acepta una sola vez: guarda versión y fecha, sin dispositivo, y no vuelve a pedirlo aunque cambien los documentos', function () {
    cuentaDeLaOficina();
    $token = entrarLegal();

    comoDispositivo($token)->postJson('/api/cuenta/aceptaciones', versionesVigentes())->assertOk()->assertExactJson(['legal_pendiente' => null]);

    $filas = DB::table('sec_aceptaciones')->get();
    expect($filas->pluck('documento')->all())->toEqualCanonicalizing(['terminos', 'privacidad'])
        ->and($filas->whereNull('aceptado_en')->count())->toBe(0)
        ->and($filas->whereNotNull('uuid_dispositivo')->count())->toBe(0)
        ->and(DB::table('plt_bitacoras')->where('tabla', 'sec_aceptaciones')->count())->toBe(0);

    config(['legal.documentos.terminos.version' => '2099-1', 'legal.documentos.privacidad.version' => '2099-1']);

    comoDispositivo($token)->getJson('/api/auth/sesion')->assertOk()->assertJsonPath('legal_pendiente', null);
    comoDispositivo($token)->postJson('/api/cuenta/aceptaciones', versionesVigentes())->assertOk();
    expect(DB::table('sec_aceptaciones')->count())->toBe(2);
});

it('una versión vieja o ausente no cuenta como aceptación', function (array $cuerpo, array $campos) {
    cuentaDeLaOficina();

    comoDispositivo(entrarLegal())->postJson('/api/cuenta/aceptaciones', $cuerpo)
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'version_legal_desactualizada')
        ->assertJsonValidationErrors($campos);

    expect(DB::table('sec_aceptaciones')->count())->toBe(0);
})->with([
    'vieja' => [fn (): array => [...versionesVigentes(), 'terminos_version' => '2000-1'], ['terminos_version']],
    'ausente' => [[], ['terminos_version', 'privacidad_version']],
]);

it('con la aceptación pendiente el servidor no deja publicar, ofertar, escribir ni subir fotos', function (string $metodo, string $ruta) {
    cuentaDeLaOficina();

    comoDispositivo(entrarLegal())->json($metodo, $ruta)
        ->assertForbidden()
        ->assertJsonPath('codigo', 'aceptacion_pendiente')
        ->assertJsonPath('legal_pendiente.terminos.version', config('legal.documentos.terminos.version'));
})->with([
    'crear solicitud' => ['POST', '/api/solicitudes'],
    'publicar' => ['POST', '/api/solicitudes/1/publicar'],
    'ofertar' => ['POST', '/api/solicitudes/1/ofertas'],
    'chat' => ['POST', '/api/solicitudes/1/mensajes'],
    'foto del chat' => ['POST', '/api/solicitudes/1/mensajes/fotos'],
    'foto de perfil' => ['PUT', '/api/perfil/foto'],
    'selfie' => ['PUT', '/api/verificacion/selfie'],
]);

it('después de aceptar, la compuerta deja pasar', function () {
    cuentaDeLaOficina();
    $token = entrarLegal();
    comoDispositivo($token)->postJson('/api/cuenta/aceptaciones', versionesVigentes())->assertOk();

    expect(comoDispositivo($token)->putJson('/api/perfil/foto')->json('codigo'))->not->toBe('aceptacion_pendiente');
});

it('las rutas de la compuerta existen', function () {
    foreach (ExigirAceptacionLegal::EXIGEN as $nombre) {
        expect(Route::has($nombre))->toBeTrue("La ruta {$nombre} no existe.");
    }
});

it('aceptar exige sesión y no falla si la cuenta no debe nada', function () {
    test()->postJson('/api/cuenta/aceptaciones', [])->assertStatus(401);

    comoDispositivo(entrarLegal())->postJson('/api/cuenta/aceptaciones', [])->assertOk()->assertExactJson(['legal_pendiente' => null]);
    expect(DB::table('sec_aceptaciones')->count())->toBe(0);
});
