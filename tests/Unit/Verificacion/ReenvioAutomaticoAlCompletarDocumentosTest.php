<?php

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Verificacion\Aplicacion\CargarDocumento;
use App\Dominios\Verificacion\Contratos\CargaDocumentos;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0100, punto D.14: toda cuenta (cliente, proveedor y operador) reenvía sola a revisión al completar sus
 * documentos de identidad, igual que ya hacía el cliente. El mecanismo es el evento
 * `Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados`, que `Solicitudes` escucha para el cliente
 * ({@see \App\Dominios\Solicitudes\Aplicacion\ReenviarClienteSiEstaCompleto}) y `Proveedores` para el
 * proveedor y el operador ({@see \App\Dominios\Proveedores\Aplicacion\ReenviarSiEstaCompleto}): `Verificacion`
 * no conoce la máquina de estados de nadie, solo anuncia que el sujeto terminó de subir.
 */

uses(TestCase::class);

const RAD_USUARIO_CLIENTE = 701;
const RAD_CLIENTE_ID = 61;
const RAD_USUARIO_OPERADOR = 702;
const RAD_PROVEEDOR_TERCERO_ID = 62;
const RAD_OPERADOR_ID = 63;

beforeEach(function () {
    Storage::fake('local');

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_sol_clientes_table',
        'create_sol_cliente_cambios_estado_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
    ]);

    foreach (['sol_cliente_cambios_estado', 'sol_clientes', 'prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();

    foreach ([RAD_USUARIO_CLIENTE, RAD_USUARIO_OPERADOR] as $id) {
        DB::table('sec_usuarios')->insert(['id' => $id, 'name' => "U{$id}", 'username' => "u{$id}", 'password' => 'x', 'type' => 'interno', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
});

function radCliente(string $estado): void
{
    DB::table('sol_clientes')->insert([
        'id' => RAD_CLIENTE_ID, 'usuario_id' => RAD_USUARIO_CLIENTE, 'tipo' => 'persona', 'razon_social' => 'Cliente de prueba',
        'documento_fiscal' => null, 'telefono' => null, 'estado' => $estado, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function radOperador(string $estado): void
{
    DB::table('prv_proveedores')->insert([
        'id' => RAD_PROVEEDOR_TERCERO_ID, 'usuario_titular_id' => RAD_USUARIO_OPERADOR, 'tipo' => 'tercero', 'razon_social' => 'Fumigaciones de prueba',
        'documento_fiscal' => '999', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('prv_operadores')->insert([
        'id' => RAD_OPERADOR_ID, 'proveedor_id' => RAD_PROVEEDOR_TERCERO_ID, 'usuario_id' => RAD_USUARIO_OPERADOR, 'estado' => $estado,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Sube la selfie y la cédula por los dos lados (los tres requisitos por defecto) de `$sujetoId` bajo `$sujetoTipo`. */
function radCompletarDocumentos(string $sujetoTipo, int $sujetoId, int $usuarioId): void
{
    $cargar = app(CargaDocumentos::class);

    foreach (['selfie', 'cedula_anverso', 'cedula_reverso'] as $tipo) {
        $cargar->cargar($sujetoTipo, $sujetoId, $tipo, UploadedFile::fake()->image("{$tipo}.jpg", 640, 480), null, $usuarioId);
    }
}

test('un cliente rechazado que completa sus documentos vuelve solo a la cola de revisión', function () {
    radCliente('rechazado');

    radCompletarDocumentos('cliente', RAD_CLIENTE_ID, RAD_USUARIO_CLIENTE);

    expect(DB::table('sol_clientes')->where('id', RAD_CLIENTE_ID)->value('estado'))->toBe('pendiente');

    $historial = DB::table('sol_cliente_cambios_estado')->where('cliente_id', RAD_CLIENTE_ID)->orderByDesc('id')->first();
    expect($historial->accion)->toBe('reenviar')
        ->and($historial->origen)->toBe('solicitante')
        ->and($historial->actor_usuario_id)->toBe(RAD_USUARIO_CLIENTE);
});

test('un cliente pendiente no se toca al subir: no hay nada que reenviar', function () {
    radCliente('pendiente');

    radCompletarDocumentos('cliente', RAD_CLIENTE_ID, RAD_USUARIO_CLIENTE);

    expect(DB::table('sol_clientes')->where('id', RAD_CLIENTE_ID)->value('estado'))->toBe('pendiente')
        ->and(DB::table('sol_cliente_cambios_estado')->where('cliente_id', RAD_CLIENTE_ID)->count())->toBe(0);
});

test('un cliente rechazado al que todavía le falta un documento no reenvía', function () {
    radCliente('rechazado');

    app(CargaDocumentos::class)->cargar('cliente', RAD_CLIENTE_ID, 'selfie', UploadedFile::fake()->image('s.jpg', 640, 480), null, RAD_USUARIO_CLIENTE);

    expect(DB::table('sol_clientes')->where('id', RAD_CLIENTE_ID)->value('estado'))->toBe('rechazado')
        ->and(DB::table('sol_cliente_cambios_estado')->where('cliente_id', RAD_CLIENTE_ID)->count())->toBe(0);
});

test('un operador rechazado que completa sus documentos vuelve solo a la cola de revisión', function () {
    radOperador('rechazado');

    radCompletarDocumentos('operador', RAD_OPERADOR_ID, RAD_USUARIO_OPERADOR);

    expect(DB::table('prv_operadores')->where('id', RAD_OPERADOR_ID)->value('estado'))->toBe('pendiente');

    $historial = DB::table('prv_cambios_estado')->where('sujeto_tipo', 'operador')->where('sujeto_id', RAD_OPERADOR_ID)->orderByDesc('id')->first();
    expect($historial->accion)->toBe('reenviar')
        ->and($historial->origen)->toBe('solicitante')
        ->and($historial->actor_usuario_id)->toBe(RAD_USUARIO_OPERADOR);
});

test('el dron nunca dispara el evento de reenvío: no tiene cuenta de app', function () {
    Event::fake([DocumentosDeSujetoActualizados::class]);

    app(CargarDocumento::class)->ejecutar(TipoSujeto::Dron, 1, TipoDocumento::Selfie, UploadedFile::fake()->image('d.jpg', 640, 480), null, RAD_USUARIO_OPERADOR);

    Event::assertNotDispatched(DocumentosDeSujetoActualizados::class);
});
