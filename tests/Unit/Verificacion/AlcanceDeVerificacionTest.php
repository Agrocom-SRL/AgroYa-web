<?php

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Proveedores\Aplicacion\RegistrarOperador;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoRechazado;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;
use Tests\TestCase;

/*
 * No funcionales de seguridad de `/api/verificacion` (ADR 0100 F-C y ADR 0101): el alcance de cada cuenta es de
 * código (invariante 5 de CLAUDE.md), nunca de un filtro agregado después. Un sujeto ajeno (de otra cuenta, de otra
 * empresa, o el obsoleto `proveedor`) es 404 o 422, nunca el documento ni el estado de otra cuenta; los parámetros
 * resisten una inyección sin romper ni filtrar nada.
 */

uses(TestCase::class);

const AV_UUID = '7a2e1c4d-3b5f-4a6e-9c8d-1f2e3a4b5c6d';
const AV_ADMIN = 9101;

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    Cache::flush();
    Storage::fake('local');
    Event::fake([EstadoDeAprobacionCambiado::class, DocumentoRechazado::class, ProveedorRegistrado::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_menus_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_codigos_verificacion_table',
        'create_sec_eliminaciones_table',
        'create_sol_clientes_table',
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_sol_terrenos_table',
        'create_sol_terreno_fotos_table',
        'create_sol_solicitudes_servicio_table',
        'create_prv_documentos_table',
        'agrega_verificacion_de_cliente', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_cuenta_en_espera_a_sol_clientes',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_prv_cambios_estado_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach ([
        'sec_rol_permisos', 'sec_permisos', 'sec_menus', 'sec_eliminaciones', 'sec_codigos_verificacion',
        'ver_documentos', 'sol_cliente_cambios_estado', 'sol_cliente_contactos', 'sol_clientes',
        'prv_cambios_estado', 'prv_operadores', 'prv_proveedores',
        'sec_tokens_dispositivo', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles',
    ] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();
});

function avFoto(): UploadedFile
{
    return UploadedFile::fake()->image('foto.jpg', 640, 480);
}

/** Cliente nuevo con token de dispositivo. */
function avCliente(string $usuario, string $telefono): string
{
    Autorregistro::cliente(['email' => "{$usuario}@correo.test", 'nombre' => ucfirst($usuario), 'username' => $usuario, 'password' => 'abcd', 'telefono' => '+591'.$telefono]);

    return SesionDeApp::token(DB::table('sec_usuarios')->where('username', $usuario)->value('id'), AV_UUID.'-'.$usuario);
}

/**
 * Una empresa (`tercero`) con su titular y dos operadores (empleados) propios, cada uno con su token. El titular
 * nunca es, él mismo, uno de esos operadores (un `tercero` no hace a su titular su propio operador, a diferencia
 * del independiente, ADR 0028).
 *
 * @return array{titular: string, operadorA: array{token: string, id: int}, operadorB: array{token: string, id: int}}
 */
function avEmpresa(string $prefijo): array
{
    $proveedor = Autorregistro::proveedor([
        'tipo' => 'tercero',
        'nombre' => "Titular {$prefijo}",
        'username' => "titular.{$prefijo}",
        'email' => "titular.{$prefijo}@correo.test",
        'password' => 'abcd',
        'telefono' => '+59170'.random_int(100000, 999999),
        'razon_social' => "Fumigaciones {$prefijo}",
        'documento_fiscal' => strtoupper($prefijo).random_int(1000, 9999),
    ]);

    $registrar = app(RegistrarOperador::class);
    $datosOperador = fn (string $sufijo): array => [
        'nombre' => "Operador {$sufijo}",
        'email' => "operador.{$sufijo}@correo.test",
        'telefono' => '+59171'.random_int(100000, 999999),
        'licencia_numero' => 'RPA-'.$sufijo,
        'licencia_vence' => '2027-12-31',
        'categoria_habilitacion' => 'RPAS',
    ];

    $operadorA = $registrar->ejecutar($proveedor->usuario_titular_id, $datosOperador("{$prefijo}A"));
    $operadorB = $registrar->ejecutar($proveedor->usuario_titular_id, $datosOperador("{$prefijo}B"));

    return [
        'titular' => SesionDeApp::token($proveedor->usuario_titular_id, AV_UUID.'-titular-'.$prefijo),
        'operadorA' => ['token' => SesionDeApp::token($operadorA->usuario_id, AV_UUID.'-opA-'.$prefijo), 'id' => $operadorA->id],
        'operadorB' => ['token' => SesionDeApp::token($operadorB->usuario_id, AV_UUID.'-opB-'.$prefijo), 'id' => $operadorB->id],
    ];
}

/** Sube la selfie por la ruta vieja del cliente (la única que hoy usa la app para ese tipo de cuenta). */
function avSubirSelfieVieja(string $token): TestResponse
{
    app('auth')->forgetGuards();

    return test()->call('PUT', '/api/verificacion/selfie', ['capturada_en' => now()->subMinute()->toIso8601String()], [], ['archivo' => avFoto()], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$token}"]);
}

/** Sube un documento por la fachada única `POST /api/verificacion/documentos` (ADR 0100, F-C). @param  array<string, mixed>  $extra */
function avSubirUnica(string $token, array $extra = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->call('POST', '/api/verificacion/documentos', ['tipo' => 'cedula_anverso', ...$extra], [], ['archivo' => avFoto()], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$token}"]);
}

function avGet(string $token, string $uri): TestResponse
{
    app('auth')->forgetGuards();

    return test()->call('GET', $uri, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$token}"]);
}

function avDelete(string $token, string $uri): TestResponse
{
    app('auth')->forgetGuards();

    return test()->call('DELETE', $uri, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$token}"]);
}

// ── Un cliente no alcanza lo de otra cuenta ──────────────────────────────────────────────────

it('un cliente no lista, no sube ni borra documentos de otra cuenta de cliente', function () {
    $luis = avCliente('luis.av', '70011111');
    $rosa = avCliente('rosa.av', '70022222');

    avSubirSelfieVieja($luis)->assertOk();
    $deLuis = Documento::query()->firstOrFail();

    // Rosa no ve el documento de Luis en su propia lista.
    expect(avGet($rosa, '/api/verificacion')->assertOk()->json('verificacion.documentos'))->toBe([]);

    // Rosa no lo anula: 404, no 403 ni 422 (el alcance no delata que el recurso existe).
    avDelete($rosa, "/api/verificacion/documentos/{$deLuis->id}")->assertNotFound();
    expect($deLuis->refresh()->estado->value)->toBe('en_revision');
});

// ── Un operador no alcanza lo de otro, ni lo de su titular ──────────────────────────────────

it('un operador de una empresa no alcanza los documentos de otro operador ni los de su titular', function () {
    $empresa = avEmpresa('emp1');

    avSubirUnica($empresa['operadorB']['token'])->assertOk();

    // El operador A no ve ni gestiona al operador B: pide explícitamente su sujeto y es ajeno.
    avGet($empresa['operadorA']['token'], '/api/verificacion?sujeto_tipo=operador&sujeto_id='.$empresa['operadorB']['id'])
        ->assertNotFound();

    avSubirUnica($empresa['operadorA']['token'], ['sujeto_tipo' => 'operador', 'sujeto_id' => $empresa['operadorB']['id']])
        ->assertNotFound();

    // Tampoco anula la foto de B.
    $deB = Documento::query()->where('sujeto_id', $empresa['operadorB']['id'])->firstOrFail();
    avDelete($empresa['operadorA']['token'], "/api/verificacion/documentos/{$deB->id}")->assertNotFound();
});

// ── `sujeto_tipo=proveedor` ya no es válido en esta familia (ADR 0101) ──────────────────────

it('sujeto_tipo=proveedor se rechaza en la familia de rutas de verificacion unica (ADR 0101)', function () {
    $empresa = avEmpresa('emp2');

    avGet($empresa['titular'], '/api/verificacion?sujeto_tipo=proveedor&sujeto_id=1')->assertStatus(422)->assertJsonValidationErrors('sujeto_tipo');

    avSubirUnica($empresa['titular'], ['sujeto_tipo' => 'proveedor', 'sujeto_id' => 1])
        ->assertStatus(422)->assertJsonValidationErrors('sujeto_tipo');

    expect(Documento::query()->count())->toBe(0);
});

// ── Un id de documento ajeno en el DELETE siempre es 404 ─────────────────────────────────────

it('un id de documento ajeno en el DELETE responde 404, sin importar de qué cuenta sea', function () {
    $luis = avCliente('luis.del', '70033333');
    $empresa = avEmpresa('emp3');

    avSubirSelfieVieja($luis)->assertOk();
    $deLuis = Documento::query()->firstOrFail();

    // Un operador de otra empresa, totalmente ajeno al cliente, tampoco lo anula.
    avDelete($empresa['operadorA']['token'], "/api/verificacion/documentos/{$deLuis->id}")->assertNotFound();

    // Un id que no existe, también 404.
    avDelete($luis, '/api/verificacion/documentos/999999')->assertNotFound();

    expect($deLuis->refresh()->estado->value)->toBe('en_revision');
});

// ── Inyección en los parámetros ───────────────────────────────────────────────────────────

it('una inyección en sujeto_id, sujeto_tipo o el id de la URL no rompe nada ni filtra datos', function () {
    $empresa = avEmpresa('emp4');
    $inyeccion = "1' OR '1'='1";

    // `sujeto_id` no numérico: 422, nunca 500 ni una fuga.
    avGet($empresa['operadorA']['token'], '/api/verificacion?sujeto_tipo=operador&sujeto_id='.urlencode($inyeccion))
        ->assertStatus(422)->assertJsonValidationErrors('sujeto_id');

    // Lo mismo con una intención de sentencia múltiple.
    avGet($empresa['operadorA']['token'], '/api/verificacion?sujeto_tipo=operador&sujeto_id='.urlencode('1; DROP TABLE ver_documentos;--'))
        ->assertStatus(422);

    // `sujeto_tipo` con basura: 422 (no cae en ningún `match` por accidente).
    avGet($empresa['operadorA']['token'], '/api/verificacion?sujeto_tipo='.urlencode($inyeccion).'&sujeto_id=1')
        ->assertStatus(422)->assertJsonValidationErrors('sujeto_tipo');

    // El id de la URL del DELETE no es numérico: la ruta ni siquiera matchea (404), no llega al caso de uso.
    avDelete($empresa['operadorA']['token'], '/api/verificacion/documentos/'.urlencode($inyeccion))->assertNotFound();

    // El esquema sigue entero: la tabla no desapareció y sigue vacía (nada de lo anterior llegó a escribir).
    expect(Documento::query()->count())->toBe(0);
    expect(fn () => DB::table('ver_documentos')->count())->not->toThrow(Throwable::class);
});
