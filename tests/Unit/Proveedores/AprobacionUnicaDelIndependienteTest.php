<?php

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0096, punto 2: aprobar a un operador independiente (titular) aprueba en el mismo paso a su proveedor —
 * misma persona, dos filas (`prv_proveedores` y `prv_operadores`), una sola decisión. Antes de este cambio el
 * administrador tenía que repetir la acción en las dos fichas (y, si una fallaba, como el bug corregido en el
 * PR #658, quedaban desparejas). Reutiliza `SujetosEquivalentes::otro()`, la misma resolución del PR #658.
 */

uses(TestCase::class);

const AU_USUARIO = 701;
const AU_PROVEEDOR_ID = 21;
const AU_OPERADOR_ID = 22;
const AU_ADMIN = 900;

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
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    Event::fake([EstadoDeAprobacionCambiado::class]);
});

/** Independiente con proveedor y operador en el mismo estado (el caso normal, sincronizado). */
function auIndependiente(string $estado = 'pendiente'): void
{
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => AU_PROVEEDOR_ID, 'usuario_titular_id' => AU_USUARIO, 'tipo' => 'independiente', 'razon_social' => 'Juana Mamani',
        'documento_fiscal' => '1234567', 'telefono' => '+59170099887', 'estado' => $estado, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => AU_OPERADOR_ID, 'proveedor_id' => AU_PROVEEDOR_ID, 'usuario_id' => AU_USUARIO, 'estado' => $estado,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

/** Una empresa (`tercero`) con un operador vinculado: no tiene fila de proveedor propia. */
function auOperadorDeEmpresa(string $estado = 'pendiente'): void
{
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => AU_PROVEEDOR_ID, 'usuario_titular_id' => null, 'tipo' => 'tercero', 'razon_social' => 'Fumigaciones Oriente SRL',
        'documento_fiscal' => '7654321', 'telefono' => null, 'estado' => 'aprobado', 'aprobado_en' => $ahora,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => AU_OPERADOR_ID, 'proveedor_id' => AU_PROVEEDOR_ID, 'usuario_id' => AU_USUARIO, 'estado' => $estado,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

function auDocumentosCompletos(string $sujetoTipo, int $sujetoId): void
{
    foreach (['selfie', 'cedula_anverso', 'cedula_reverso'] as $tipo) {
        DB::table('ver_documentos')->insert([
            'sujeto_tipo' => $sujetoTipo, 'sujeto_id' => $sujetoId, 'tipo' => $tipo, 'archivo_ref' => 'x.pdf',
            'mime' => 'application/pdf', 'bytes' => 10, 'estado' => 'aprobado', 'subido_por' => AU_USUARIO,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

function auProveedor(): object
{
    return DB::table('prv_proveedores')->where('id', AU_PROVEEDOR_ID)->first();
}

function auOperador(): object
{
    return DB::table('prv_operadores')->where('id', AU_OPERADOR_ID)->first();
}

function auEjecutar(TipoSujeto $tipo, int $id, AccionAprobacion $accion, ?string $motivo = null): void
{
    app(ResolverAprobacion::class)->ejecutar($tipo, $id, $accion, AU_ADMIN, $motivo);
}

test('aprobar al operador independiente aprueba en el mismo paso a su proveedor', function () {
    auIndependiente('pendiente');
    auDocumentosCompletos('proveedor', AU_PROVEEDOR_ID);

    auEjecutar(TipoSujeto::Operador, AU_OPERADOR_ID, AccionAprobacion::Aprobar);

    expect(auOperador()->estado)->toBe('aprobado')
        ->and(auProveedor()->estado)->toBe('aprobado')
        ->and(DB::table('prv_cambios_estado')->where('sujeto_tipo', 'operador')->where('estado_nuevo', 'aprobado')->count())->toBe(1)
        ->and(DB::table('prv_cambios_estado')->where('sujeto_tipo', 'proveedor')->where('estado_nuevo', 'aprobado')->count())->toBe(1);

    // Un solo aviso: la persona de las dos filas es la misma cuenta.
    Event::assertDispatchedTimes(EstadoDeAprobacionCambiado::class, 1);
    Event::assertDispatched(EstadoDeAprobacionCambiado::class, fn (EstadoDeAprobacionCambiado $evento): bool => $evento->sujetoTipo === 'operador'
        && $evento->usuariosDestinatarios === [AU_USUARIO]);
});

test('pedir la acción desde el lado del proveedor también sincroniza al operador', function () {
    auIndependiente('pendiente');
    auDocumentosCompletos('operador', AU_OPERADOR_ID);

    auEjecutar(TipoSujeto::Proveedor, AU_PROVEEDOR_ID, AccionAprobacion::Aprobar);

    expect(auProveedor()->estado)->toBe('aprobado')
        ->and(auOperador()->estado)->toBe('aprobado');
    Event::assertDispatchedTimes(EstadoDeAprobacionCambiado::class, 1);
});

test('suspender al operador independiente suspende también a su proveedor, con una fila de historial para cada uno', function () {
    auIndependiente('aprobado');

    auEjecutar(TipoSujeto::Operador, AU_OPERADOR_ID, AccionAprobacion::Suspender, 'Dron sin mantenimiento');

    expect(auOperador()->estado)->toBe('suspendido')
        ->and(auProveedor()->estado)->toBe('suspendido')
        ->and(DB::table('prv_cambios_estado')->count())->toBe(2);
});

test('si el proveedor ya está en el estado destino no se le escribe un historial de más ni se repite el aviso', function () {
    // El bug corregido en #658: el proveedor ya había quedado aprobado por su cuenta.
    auIndependiente('pendiente');
    DB::table('prv_proveedores')->where('id', AU_PROVEEDOR_ID)->update(['estado' => 'aprobado']);
    auDocumentosCompletos('proveedor', AU_PROVEEDOR_ID);

    auEjecutar(TipoSujeto::Operador, AU_OPERADOR_ID, AccionAprobacion::Aprobar);

    expect(auOperador()->estado)->toBe('aprobado')
        ->and(auProveedor()->estado)->toBe('aprobado')
        ->and(DB::table('prv_cambios_estado')->count())->toBe(1) // solo la fila del operador: el proveedor no cambió.
        ->and(DB::table('prv_cambios_estado')->where('sujeto_tipo', 'proveedor')->count())->toBe(0);
    Event::assertDispatchedTimes(EstadoDeAprobacionCambiado::class, 1);
});

test('si el otro lado está en un estado desde el que la acción no corresponde, no se aplica nada', function () {
    // El operador ya está suspendido (con motivo); el proveedor se quedó pendiente. "Aprobar" el proveedor no
    // corresponde para un sujeto suspendido (hace falta "Rehabilitar"): la operación entera se revierte.
    auIndependiente('pendiente');
    DB::table('prv_operadores')->where('id', AU_OPERADOR_ID)->update(['estado' => 'suspendido', 'motivo_estado' => 'Motivo']);
    auDocumentosCompletos('proveedor', AU_PROVEEDOR_ID);

    expect(fn () => auEjecutar(TipoSujeto::Proveedor, AU_PROVEEDOR_ID, AccionAprobacion::Aprobar))
        ->toThrow(TransicionDeAprobacionInvalida::class);

    expect(auProveedor()->estado)->toBe('pendiente')
        ->and(auOperador()->estado)->toBe('suspendido')
        ->and(DB::table('prv_cambios_estado')->count())->toBe(0);
    Event::assertNotDispatched(EstadoDeAprobacionCambiado::class);
});

const AU_OPERADOR_OTRO_ID = 23;

/**
 * Un `tercero` con DOS operadores, donde uno de ellos (`AU_OPERADOR_ID`) es también el titular del proveedor
 * (`usuario_titular_id = usuario_id`), el mismo dato que ahora hace equivalentes los documentos (#704). El
 * otro operador (`AU_OPERADOR_OTRO_ID`) es una persona distinta, sin relación con el titular.
 */
function auTerceroConTitularOperador(string $estadoProveedor, string $estadoTitular, string $estadoOtro = 'aprobado'): void
{
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => AU_PROVEEDOR_ID, 'usuario_titular_id' => AU_USUARIO, 'tipo' => 'tercero', 'razon_social' => 'Fumigaciones Oriente SRL',
        'documento_fiscal' => '7654321', 'telefono' => null, 'estado' => $estadoProveedor, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => AU_OPERADOR_ID, 'proveedor_id' => AU_PROVEEDOR_ID, 'usuario_id' => AU_USUARIO, 'estado' => $estadoTitular,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => AU_OPERADOR_OTRO_ID, 'proveedor_id' => AU_PROVEEDOR_ID, 'usuario_id' => 799, 'estado' => $estadoOtro,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

function auOperadorOtro(): object
{
    return DB::table('prv_operadores')->where('id', AU_OPERADOR_OTRO_ID)->first();
}

/*
 * El bug del PR #704 generalizó `SujetosEquivalentes::otro()` (la sincronización de ESTADO que usa
 * ResolverAprobacion, no la de documentos) a cualquier `TipoProveedor`, no solo independiente. Eso hacía que
 * decidir sobre el operador titular de un `tercero`/`propio` intentara aplicar la MISMA transición a la
 * empresa — rompiendo con `TransicionDeAprobacionInvalida` en cuanto los estados no coinciden, y si coincidían
 * por casualidad, habría congelado (vía `AptitudDeEquipo`, Flota) a TODOS los demás operadores de la empresa
 * por una decisión sobre uno solo. Un `tercero`/`propio`, aunque su titular sea también uno de sus operadores,
 * sigue teniendo máquinas de estado separadas para la empresa y para cada operador (ver docblock de
 * `SujetosEquivalentes`).
 */
test('un tercero con 2+ operadores, uno titular: aprobar al titular no toca el estado del proveedor ni del otro operador', function () {
    auTerceroConTitularOperador(estadoProveedor: 'aprobado', estadoTitular: 'pendiente', estadoOtro: 'aprobado');
    auDocumentosCompletos('operador', AU_OPERADOR_ID);

    auEjecutar(TipoSujeto::Operador, AU_OPERADOR_ID, AccionAprobacion::Aprobar);

    expect(auOperador()->estado)->toBe('aprobado')
        ->and(auProveedor()->estado)->toBe('aprobado') // ya lo estaba: no se tocó, ni se revirtió por el otro operador.
        ->and(auOperadorOtro()->estado)->toBe('aprobado') // el otro operador sigue apto, sin congelarse.
        ->and(DB::table('prv_cambios_estado')->count())->toBe(1)
        ->and(DB::table('prv_cambios_estado')->where('sujeto_tipo', 'proveedor')->count())->toBe(0);
    Event::assertDispatchedTimes(EstadoDeAprobacionCambiado::class, 1);
});

test('un tercero con 2+ operadores, uno titular: suspender al titular no toca el estado del proveedor ni del otro operador', function () {
    auTerceroConTitularOperador(estadoProveedor: 'aprobado', estadoTitular: 'aprobado', estadoOtro: 'aprobado');

    auEjecutar(TipoSujeto::Operador, AU_OPERADOR_ID, AccionAprobacion::Suspender, 'Dron sin mantenimiento');

    expect(auOperador()->estado)->toBe('suspendido')
        ->and(auProveedor()->estado)->toBe('aprobado')
        ->and(auOperadorOtro()->estado)->toBe('aprobado')
        ->and(DB::table('prv_cambios_estado')->count())->toBe(1);
});

test('un tercero con 2+ operadores, uno titular: reenviar al titular rechazado no toca el estado del proveedor', function () {
    auTerceroConTitularOperador(estadoProveedor: 'aprobado', estadoTitular: 'rechazado', estadoOtro: 'aprobado');
    auDocumentosCompletos('operador', AU_OPERADOR_ID);

    auEjecutar(TipoSujeto::Operador, AU_OPERADOR_ID, AccionAprobacion::Reenviar);

    expect(auOperador()->estado)->toBe('pendiente')
        ->and(auProveedor()->estado)->toBe('aprobado')
        ->and(auOperadorOtro()->estado)->toBe('aprobado')
        ->and(DB::table('prv_cambios_estado')->where('sujeto_tipo', 'proveedor')->count())->toBe(0);
});

test('un operador de una empresa no sincroniza nada: no tiene fila de proveedor propia', function () {
    auOperadorDeEmpresa('pendiente');
    auDocumentosCompletos('operador', AU_OPERADOR_ID);

    auEjecutar(TipoSujeto::Operador, AU_OPERADOR_ID, AccionAprobacion::Aprobar);

    expect(auOperador()->estado)->toBe('aprobado')
        ->and(auProveedor()->estado)->toBe('aprobado') // ya estaba aprobado antes, sin tocarlo
        ->and(DB::table('prv_cambios_estado')->count())->toBe(1)
        ->and(DB::table('prv_cambios_estado')->where('sujeto_tipo', 'operador')->count())->toBe(1);
    Event::assertDispatchedTimes(EstadoDeAprobacionCambiado::class, 1);
});
