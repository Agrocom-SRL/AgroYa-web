<?php

use App\Dominios\Proveedores\Contratos\SujetosEquivalentesDeProveedor;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0101, enmienda del cierre del 2026-12-21, punto 3: la equivalencia proveedor↔operador de #658 (hasta
 * ahora solo para el independiente) se extiende a un `tercero` o `propio` cuando el titular del proveedor
 * (`usuario_titular_id`) es también uno de sus propios operadores (`usuario_id`) — el mismo criterio inequívoco
 * que usa `2027_02_06_100100_migra_documentos_de_proveedor_tercero_propio_a_operador`. Un `tercero` cuyo
 * titular NO opera (el caso más común: lleva la empresa pero no es uno de sus operadores) sigue exactamente
 * igual que antes, sin equivalencia. El independiente no cambia.
 */

uses(TestCase::class);

const ETO_TITULAR = 801;
const ETO_PROVEEDOR_ID = 21;
const ETO_OPERADOR_ID = 22;

const ETO_TITULAR_NO_OPERADOR = 802;
const ETO_OPERADOR_OTRO = 803;
const ETO_PROVEEDOR_TERCERO_SIN_EQUIV_ID = 23;
const ETO_OPERADOR_TERCERO_SIN_EQUIV_ID = 24;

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
});

/** Independiente: el titular es su único operador (ADR 0028). Sin cambios por esta enmienda. */
function etoIndependiente(): void
{
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => ETO_PROVEEDOR_ID, 'usuario_titular_id' => ETO_TITULAR, 'tipo' => 'independiente', 'razon_social' => 'Juana Mamani',
        'documento_fiscal' => '1234567', 'telefono' => '+59170099887', 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => ETO_OPERADOR_ID, 'proveedor_id' => ETO_PROVEEDOR_ID, 'usuario_id' => ETO_TITULAR, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

/** `tercero` cuyo titular es TAMBIÉN uno de sus propios operadores (el caso nuevo de la enmienda). */
function etoTerceroConTitularOperador(string $tipo = 'tercero'): void
{
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => ETO_PROVEEDOR_ID, 'usuario_titular_id' => ETO_TITULAR, 'tipo' => $tipo, 'razon_social' => 'Fumigaciones Oriente SRL',
        'documento_fiscal' => '7654321', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => ETO_OPERADOR_ID, 'proveedor_id' => ETO_PROVEEDOR_ID, 'usuario_id' => ETO_TITULAR, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

/** `tercero` cuyo titular NO es uno de sus operadores (el caso más común: lleva la empresa, no opera). */
function etoTerceroConTitularNoOperador(): void
{
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => ETO_PROVEEDOR_TERCERO_SIN_EQUIV_ID, 'usuario_titular_id' => ETO_TITULAR_NO_OPERADOR, 'tipo' => 'tercero', 'razon_social' => 'Riegos del Sur SRL',
        'documento_fiscal' => '7654322', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => ETO_OPERADOR_TERCERO_SIN_EQUIV_ID, 'proveedor_id' => ETO_PROVEEDOR_TERCERO_SIN_EQUIV_ID, 'usuario_id' => ETO_OPERADOR_OTRO, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

function etoDocumentosCompletos(string $sujetoTipo, int $sujetoId): void
{
    foreach (['selfie', 'cedula_anverso', 'cedula_reverso'] as $tipo) {
        DB::table('ver_documentos')->insert([
            'sujeto_tipo' => $sujetoTipo, 'sujeto_id' => $sujetoId, 'tipo' => $tipo, 'archivo_ref' => 'x.pdf',
            'mime' => 'application/pdf', 'bytes' => 10, 'estado' => 'aprobado', 'subido_por' => ETO_TITULAR,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

test('independiente: el titular sigue siendo el equivalente de su único operador, sin cambios', function () {
    etoIndependiente();

    $equivalentes = app(SujetosEquivalentesDeProveedor::class);

    expect($equivalentes->de('proveedor', ETO_PROVEEDOR_ID))->toEqual([
        ['tipo' => 'proveedor', 'id' => ETO_PROVEEDOR_ID],
        ['tipo' => 'operador', 'id' => ETO_OPERADOR_ID],
    ])->and($equivalentes->de('operador', ETO_OPERADOR_ID))->toEqual([
        ['tipo' => 'operador', 'id' => ETO_OPERADOR_ID],
        ['tipo' => 'proveedor', 'id' => ETO_PROVEEDOR_ID],
    ]);
});

test('un tercero cuyo titular es también uno de sus operadores ve sus documentos migrados como completos', function (string $tipo) {
    etoTerceroConTitularOperador($tipo);
    // Los documentos ya viven bajo `operador` (como los dejó la migración de la enmienda del cierre del día).
    etoDocumentosCompletos('operador', ETO_OPERADOR_ID);

    $equivalentes = app(SujetosEquivalentesDeProveedor::class);

    expect($equivalentes->de('proveedor', ETO_PROVEEDOR_ID))->toEqual([
        ['tipo' => 'proveedor', 'id' => ETO_PROVEEDOR_ID],
        ['tipo' => 'operador', 'id' => ETO_OPERADOR_ID],
    ]);

    // EstadoDocumentalDeSujeto::faltantes('proveedor', id) ya no los da por faltantes: los ve a través del
    // operador equivalente, igual que el independiente.
    expect(app(VerificacionDocumental::class)->faltantes('proveedor', ETO_PROVEEDOR_ID))->toBe([]);
})->with(['tercero', 'propio']);

test('un tercero cuyo titular NO es uno de sus operadores sigue exactamente igual: sin equivalencia', function () {
    etoTerceroConTitularNoOperador();
    etoDocumentosCompletos('operador', ETO_OPERADOR_TERCERO_SIN_EQUIV_ID);

    $equivalentes = app(SujetosEquivalentesDeProveedor::class);

    expect($equivalentes->de('proveedor', ETO_PROVEEDOR_TERCERO_SIN_EQUIV_ID))->toEqual([
        ['tipo' => 'proveedor', 'id' => ETO_PROVEEDOR_TERCERO_SIN_EQUIV_ID],
    ]);

    // Los documentos del operador (otra persona) no cuentan para el proveedor: sigue faltándole todo.
    expect(app(VerificacionDocumental::class)->faltantes('proveedor', ETO_PROVEEDOR_TERCERO_SIN_EQUIV_ID))
        ->toBe(['selfie', 'cedula_anverso', 'cedula_reverso']);
});
