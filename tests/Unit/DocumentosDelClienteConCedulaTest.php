<?php

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Solicitudes\Aplicacion\CambiarEstadoDeCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Verificacion\Aplicacion\RevisarDocumento;
use App\Dominios\Verificacion\Contratos\CargaDocumentos;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoRechazado;
use App\Dominios\Verificacion\Dominio\RequisitosDocumentales;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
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
 * Documentos del cliente con la cédula por los dos lados (ADR 0098): se le pide lo mismo que al operador (selfie, cédula
 * anverso y cédula reverso), la licencia y el pasaporte ya no se aceptan, y un cliente aprobado con su documento de
 * identidad anterior no pierde nada ni ve la cédula como faltante.
 */

uses(TestCase::class);

const UUID_CEDULA_CLIENTE = '1b9e5c7a-3d2f-4e8b-9c1a-7f6e5d4c3b2a';
const ADMIN_CEDULA_CLIENTE = 9002;

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    Cache::flush();
    Storage::fake('local');
    Event::fake([EstadoDeAprobacionCambiado::class, DocumentoRechazado::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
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
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_rol_permisos', 'sec_permisos', 'sec_menus', 'sec_eliminaciones', 'sec_codigos_verificacion', 'ver_documentos', 'sol_cliente_cambios_estado', 'sol_cliente_contactos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();

    Autorregistro::cliente(['email' => 'ana.rojas@correo.test', 'nombre' => 'Ana', 'username' => 'ana.rojas', 'password' => 'abcd', 'telefono' => '+59170011223']);
    $this->token = SesionDeApp::token('ana.rojas', UUID_CEDULA_CLIENTE);
    $this->cliente = Cliente::query()->where('usuario_id', DB::table('sec_usuarios')->where('username', 'ana.rojas')->value('id'))->firstOrFail();
});

/** @param  array<string, mixed>  $campos */
function subirFotoDelCliente(string $token, string $ruta, array $campos): TestResponse
{
    app('auth')->forgetGuards();

    return test()->call('PUT', "/api/verificacion/{$ruta}", $campos, [], ['archivo' => UploadedFile::fake()->image('foto.jpg', 640, 480)], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$token}"]);
}

function verificacionDelCliente(string $token): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'])->getJson('/api/verificacion');
}

test('al cliente se le piden la selfie y la cédula por los dos lados, igual que al operador', function () {
    $requisitos = new RequisitosDocumentales;

    expect(RequisitosDocumentales::POR_DEFECTO['cliente'])->toBe(['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->and(config('proveedores.documentos_requeridos.cliente'))->toBe(['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->and($requisitos->paraSujeto(TipoSujeto::Cliente))->toBe($requisitos->paraSujeto(TipoSujeto::Operador));
});

test('un documento de identidad anterior aprobado cubre los dos lados; uno en revisión o rechazado no cubre nada', function () {
    $requisitos = new RequisitosDocumentales;
    $hoy = new DateTimeImmutable('2026-12-18');
    $anterior = static fn (string $estado): array => [['tipo' => 'selfie', 'estado' => 'aprobado', 'vence_en' => null], ['tipo' => 'documento_identidad', 'estado' => $estado, 'vence_en' => null]];

    expect($requisitos->faltantes(TipoSujeto::Cliente, $anterior('aprobado'), $hoy))->toBe([])
        ->and($requisitos->cubiertosPorHistoricos(TipoSujeto::Cliente, $anterior('aprobado'), $hoy))->toBe(['cedula_anverso', 'cedula_reverso'])
        ->and($requisitos->faltantes(TipoSujeto::Cliente, $anterior('en_revision'), $hoy))->toBe([TipoDocumento::CedulaAnverso, TipoDocumento::CedulaReverso])
        ->and($requisitos->faltantes(TipoSujeto::Cliente, $anterior('rechazado'), $hoy))->toBe([TipoDocumento::CedulaAnverso, TipoDocumento::CedulaReverso])
        // El operador nunca tuvo documento anterior: para él no sustituye nada.
        ->and($requisitos->cubiertosPorHistoricos(TipoSujeto::Operador, $anterior('aprobado'), $hoy))->toBe([]);
});

test('GET /api/verificacion informa los tres requisitos de un cliente nuevo, sin subir', function () {
    $verificacion = verificacionDelCliente($this->token)->assertOk()->json('verificacion');

    expect($verificacion['documentos_faltantes'])->toBe(['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->and($verificacion['siguiente_paso'])->toBe('subir_documentos')
        ->and(collect($verificacion['requisitos'])->map(fn (array $r): array => [$r['tipo'], $r['obligatorio'], $r['estado']])->all())->toBe([
            ['selfie', true, 'sin_subir'],
            ['cedula_anverso', true, 'sin_subir'],
            ['cedula_reverso', true, 'sin_subir'],
        ]);
});

test('el cliente sube el anverso y el reverso de la cédula y cada requisito queda en revisión', function () {
    subirFotoDelCliente($this->token, 'documento', ['tipo' => 'cedula_anverso'])
        ->assertOk()
        ->assertJsonPath('verificacion.siguiente_paso', 'subir_documentos');

    $verificacion = subirFotoDelCliente($this->token, 'documento', ['tipo' => 'cedula_reverso'])->assertOk()->json('verificacion');
    $estados = collect($verificacion['requisitos'])->mapWithKeys(fn (array $r): array => [$r['tipo'] => $r['estado']])->all();

    expect($estados)->toBe(['selfie' => 'sin_subir', 'cedula_anverso' => 'pendiente_verificacion', 'cedula_reverso' => 'pendiente_verificacion'])
        ->and(Documento::query()->where('sujeto_tipo', 'cliente')->where('sujeto_id', $this->cliente->id)->orderBy('id')->pluck('tipo')->map->value->all())
        ->toBe(['cedula_anverso', 'cedula_reverso']);
});

test('un lado rechazado se informa con su motivo y vuelve a faltar', function () {
    subirFotoDelCliente($this->token, 'documento', ['tipo' => 'cedula_anverso'])->assertOk();
    app(RevisarDocumento::class)->rechazar(Documento::query()->firstOrFail()->id, ADMIN_CEDULA_CLIENTE, 'No se lee el número');

    $verificacion = verificacionDelCliente($this->token)->assertOk()->json('verificacion');
    $anverso = collect($verificacion['requisitos'])->firstWhere('tipo', 'cedula_anverso');

    expect($verificacion['documentos_faltantes'])->toContain('cedula_anverso')
        ->and($anverso['estado'])->toBe('rechazado')
        ->and($anverso['version_actual']['motivo_rechazo'])->toBe('No se lee el número');
});

test('la licencia de conducir, el pasaporte, el documento anterior o la falta de tipo se rechazan con 422', function (?string $tipo) {
    subirFotoDelCliente($this->token, 'documento', $tipo === null ? [] : ['tipo' => $tipo])
        ->assertStatus(422)
        ->assertJsonValidationErrors('tipo');

    expect(Documento::query()->count())->toBe(0);
})->with([
    'licencia de conducir' => ['licencia_conducir'],
    'pasaporte' => ['pasaporte'],
    'documento anterior' => ['documento_identidad'],
    'sin tipo' => [null],
]);

test('un cliente aprobado con su documento de identidad anterior no tiene faltantes ni pierde la aprobación', function () {
    $carga = app(CargaDocumentos::class);
    $usuarioId = (int) $this->cliente->usuario_id;
    $carga->cargarVerificacion('cliente', $this->cliente->id, 'selfie', UploadedFile::fake()->image('s.jpg', 640, 480), now(), $usuarioId);
    $carga->cargarVerificacion('cliente', $this->cliente->id, 'documento_identidad', UploadedFile::fake()->image('d.jpg', 640, 480), null, $usuarioId);

    foreach (Documento::query()->get() as $documento) {
        app(RevisarDocumento::class)->aprobar($documento->id, ADMIN_CEDULA_CLIENTE);
    }

    app(CambiarEstadoDeCliente::class)->aprobar($this->cliente->id, ADMIN_CEDULA_CLIENTE);

    $verificacion = verificacionDelCliente($this->token)->assertOk()->json('verificacion');

    expect($verificacion['estado'])->toBe('aprobado')
        ->and($verificacion['siguiente_paso'])->toBe('listo')
        ->and($verificacion['documentos_faltantes'])->toBe([])
        ->and($verificacion['verificada_por_oficina'])->toBeFalse()
        ->and(collect($verificacion['requisitos'])->map(fn (array $r): array => [$r['tipo'], $r['obligatorio'], $r['estado']])->all())->toBe([
            ['selfie', true, 'aprobado'],
            ['documento_identidad', false, 'aprobado'],
        ]);
});

test('un cliente pendiente con el documento anterior sin aprobar debe subir la cédula por los dos lados', function () {
    app(CargaDocumentos::class)->cargarVerificacion('cliente', $this->cliente->id, 'documento_identidad', UploadedFile::fake()->image('d.jpg', 640, 480), null, (int) $this->cliente->usuario_id);

    expect(verificacionDelCliente($this->token)->assertOk()->json('verificacion.documentos_faltantes'))
        ->toBe(['selfie', 'cedula_anverso', 'cedula_reverso']);
});
