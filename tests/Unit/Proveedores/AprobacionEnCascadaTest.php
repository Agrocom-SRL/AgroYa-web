<?php

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\DocumentosIncompletos;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Notificaciones\Infraestructura\Broadcast\CuentaActualizada;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Decisión del dueño (2026-12-21; ADR 0101): aprobar a un operador aprueba en cascada, en la misma
 * operación, sus documentos en revisión (para que el chequeo de faltantes ya los cuente) y, por separado,
 * sus drones pendientes (Flota reacciona a `EstadoDeAprobacionCambiado`). Rechazar, suspender y rehabilitar
 * no cascadean. Contra el ESQUEMA REAL (SQLite en memoria).
 */

uses(TestCase::class);

const AC_USUARIO = 801;
const AC_ADMIN = 900;
const AC_PROVEEDOR_ID = 31;
const AC_OPERADOR_ID = 32;

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
        'create_flo_drones_table', 'create_flo_equipos_table', 'create_flo_dron_fotos_table', 'create_flo_dron_cambios_estado_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'flo_dron_cambios_estado', 'flo_dron_fotos', 'flo_equipos', 'flo_drones', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    // Deja pasar `EstadoDeAprobacionCambiado` y `DocumentoAprobado` de verdad: de ahí reacciona el oyente de
    // `Flota` que arma esta cascada. Lo que se faltea es el tramo final de notificaciones/tiempo real, que no
    // hace a esta prueba.
    Event::fake([AvisoDeSujeto::class, EstadoDeCuentaCambio::class, CuentaActualizada::class]);

    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => AC_PROVEEDOR_ID, 'usuario_titular_id' => AC_USUARIO, 'tipo' => 'independiente', 'razon_social' => 'Juana Mamani',
        'documento_fiscal' => '1234567', 'telefono' => '+59170099887', 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => AC_OPERADOR_ID, 'proveedor_id' => AC_PROVEEDOR_ID, 'usuario_id' => AC_USUARIO, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
});

function acDocumentoEnRevision(string $sujetoTipo, int $sujetoId, string $tipo): void
{
    DB::table('ver_documentos')->insert([
        'sujeto_tipo' => $sujetoTipo, 'sujeto_id' => $sujetoId, 'tipo' => $tipo, 'archivo_ref' => "{$tipo}.pdf",
        'mime' => 'application/pdf', 'bytes' => 10, 'estado' => 'en_revision', 'subido_por' => AC_USUARIO,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @param  list<string>  $excepto */
function acDocumentosObligatoriosEnRevision(string $sujetoTipo, int $sujetoId, array $excepto = []): void
{
    foreach (array_diff(['selfie', 'cedula_anverso', 'cedula_reverso'], $excepto) as $tipo) {
        acDocumentoEnRevision($sujetoTipo, $sujetoId, $tipo);
    }
}

function acDron(string $modelo): int
{
    $dron = app(RegistrarDron::class)->ejecutarParaProveedor(AC_PROVEEDOR_ID, AC_ADMIN, ['marca' => 'DJI', 'modelo' => $modelo, 'capacidad_tanque_l' => '40.00']);

    return $dron->id;
}

function acFotoEnRevision(int $dronId): void
{
    DB::table('flo_dron_fotos')->insert([
        'dron_id' => $dronId, 'archivo' => "drones/{$dronId}/foto.jpg", 'estado' => 'en_revision', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function acOperador(): object
{
    return DB::table('prv_operadores')->where('id', AC_OPERADOR_ID)->first();
}

function acResolver(): void
{
    app(ResolverAprobacion::class)->ejecutar(TipoSujeto::Operador, AC_OPERADOR_ID, AccionAprobacion::Aprobar, AC_ADMIN);
}

test('aprobar el operador aprueba sus documentos en revisión y el dron pendiente, y el equipo queda armado', function () {
    acDocumentosObligatoriosEnRevision('operador', AC_OPERADOR_ID);
    $dronId = acDron('T40');
    acFotoEnRevision($dronId);

    acResolver();

    expect(acOperador()->estado)->toBe('aprobado')
        ->and(DB::table('ver_documentos')->where('sujeto_id', AC_OPERADOR_ID)->where('estado', 'aprobado')->count())->toBe(3)
        ->and(DB::table('flo_drones')->where('id', $dronId)->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_dron_fotos')->where('dron_id', $dronId)->value('estado'))->toBe('aprobada');

    $equipo = DB::table('flo_equipos')->where('dron_id', $dronId)->first();
    expect($equipo)->not->toBeNull()
        ->and((int) $equipo->operador_id)->toBe(AC_OPERADOR_ID)
        ->and($equipo->vigente_hasta)->toBeNull();
});

test('con dos drones pendientes, al aprobar al operador queda un equipo con uno y el otro dron aprobado sin equipo', function () {
    acDocumentosObligatoriosEnRevision('operador', AC_OPERADOR_ID);
    $dronA = acDron('T40');
    $dronB = acDron('T50');
    acFotoEnRevision($dronA);
    acFotoEnRevision($dronB);

    acResolver();

    expect(DB::table('flo_drones')->where('id', $dronA)->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_drones')->where('id', $dronB)->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_equipos')->count())->toBe(1);

    $conEquipo = DB::table('flo_equipos')->value('dron_id');
    $sinEquipo = $conEquipo === $dronA ? $dronB : $dronA;
    expect(DB::table('flo_equipos')->where('dron_id', $sinEquipo)->exists())->toBeFalse();
});

test('si falta un documento obligatorio que no se subió, la aprobación falla y no aprueba nada (ni los documentos en revisión ni el dron)', function () {
    acDocumentosObligatoriosEnRevision('operador', AC_OPERADOR_ID, excepto: ['cedula_reverso']);
    $dronId = acDron('T40');
    acFotoEnRevision($dronId);

    expect(fn () => acResolver())->toThrow(DocumentosIncompletos::class);

    expect(acOperador()->estado)->toBe('pendiente')
        // La transacción se revirtió entera: lo que la cascada ya había aprobado también se deshace.
        ->and(DB::table('ver_documentos')->where('sujeto_id', AC_OPERADOR_ID)->where('estado', 'en_revision')->count())->toBe(2)
        ->and(DB::table('ver_documentos')->where('sujeto_id', AC_OPERADOR_ID)->where('estado', 'aprobado')->count())->toBe(0)
        ->and(DB::table('flo_drones')->where('id', $dronId)->value('estado'))->toBe('pendiente')
        ->and(DB::table('flo_dron_fotos')->where('dron_id', $dronId)->value('estado'))->toBe('en_revision');
});

test('rechazar al operador no aprueba nada en cascada', function () {
    acDocumentosObligatoriosEnRevision('operador', AC_OPERADOR_ID);
    $dronId = acDron('T40');
    acFotoEnRevision($dronId);

    app(ResolverAprobacion::class)->ejecutar(TipoSujeto::Operador, AC_OPERADOR_ID, AccionAprobacion::Rechazar, AC_ADMIN, 'No corresponde');

    expect(acOperador()->estado)->toBe('rechazado')
        ->and(DB::table('ver_documentos')->where('sujeto_id', AC_OPERADOR_ID)->where('estado', 'en_revision')->count())->toBe(3)
        ->and(DB::table('flo_drones')->where('id', $dronId)->value('estado'))->toBe('pendiente');
});
