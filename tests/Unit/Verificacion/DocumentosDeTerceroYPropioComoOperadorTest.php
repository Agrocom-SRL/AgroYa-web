<?php

use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0101, enmienda del cierre del 2026-12-21: la migración
 * `2027_02_06_100100_migra_documentos_de_proveedor_tercero_propio_a_operador` mueve los documentos bajo sujeto
 * `proveedor` de un `tercero` o `propio` a `operador` SOLO cuando el titular del proveedor es también uno de sus
 * propios operadores (`usuario_id` del operador = `usuario_titular_id` del proveedor) — el caso más común de un
 * `tercero` con personal a cargo (el titular no opera él mismo) no tiene equivalencia y no se toca.
 */

uses(TestCase::class);

const DTP_TITULAR_OPERA = 701;
const DTP_PROVEEDOR_TERCERO_TITULAR_OPERA = 71;
const DTP_OPERADOR_DEL_TITULAR = 72;
const DTP_OTRO_OPERADOR = 73;

const DTP_TITULAR_NO_OPERA = 702;
const DTP_PROVEEDOR_PROPIO = 74;
const DTP_OPERADOR_AJENO = 75;

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();

    // Un `tercero` cuyo titular TAMBIÉN opera su propio dron: hay a quién traducir.
    DB::table('prv_proveedores')->insert([
        'id' => DTP_PROVEEDOR_TERCERO_TITULAR_OPERA, 'usuario_titular_id' => DTP_TITULAR_OPERA, 'tipo' => 'tercero', 'razon_social' => 'Fumigaciones del Valle SRL',
        'documento_fiscal' => '9988776', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => DTP_OPERADOR_DEL_TITULAR, 'proveedor_id' => DTP_PROVEEDOR_TERCERO_TITULAR_OPERA, 'usuario_id' => DTP_TITULAR_OPERA, 'estado' => 'aprobado',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    // Otro operador de la misma empresa, que no es el titular: nunca es el destino.
    DB::table('prv_operadores')->insert([
        'id' => DTP_OTRO_OPERADOR, 'proveedor_id' => DTP_PROVEEDOR_TERCERO_TITULAR_OPERA, 'usuario_id' => 777, 'estado' => 'aprobado',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    // `propio` (Agrocom) cuyo titular NO es uno de sus operadores: sin equivalencia, no se toca.
    DB::table('prv_proveedores')->insert([
        'id' => DTP_PROVEEDOR_PROPIO, 'usuario_titular_id' => DTP_TITULAR_NO_OPERA, 'tipo' => 'propio', 'razon_social' => 'Agrocom SRL',
        'documento_fiscal' => '1112223', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => DTP_OPERADOR_AJENO, 'proveedor_id' => DTP_PROVEEDOR_PROPIO, 'usuario_id' => 888, 'estado' => 'aprobado',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
});

function dtpDocumento(string $sujetoTipo, int $sujetoId, string $tipo, string $estado): int
{
    $ahora = now();

    return DB::table('ver_documentos')->insertGetId([
        'sujeto_tipo' => $sujetoTipo, 'sujeto_id' => $sujetoId, 'tipo' => $tipo, 'estado' => $estado,
        'archivo_ref' => 'x/documentos/a.jpg', 'mime' => 'image/jpeg', 'bytes' => 1000,
        'subido_por' => DTP_TITULAR_OPERA, 'revisado_por' => $estado === 'aprobado' ? 900 : null,
        'revisado_en' => $estado === 'aprobado' ? (string) now() : null, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

function dtpMigracionDelIndependiente(): object
{
    $archivos = glob(database_path('migrations/*_migra_documentos_de_proveedor_independiente_a_operador.php')) ?: [];
    expect($archivos)->toHaveCount(1);

    return require $archivos[0];
}

function dtpMigracion(): object
{
    $archivos = glob(database_path('migrations/*_migra_documentos_de_proveedor_tercero_propio_a_operador.php')) ?: [];
    expect($archivos)->toHaveCount(1);

    return require $archivos[0];
}

test('mueve el documento de un tercero cuyo titular opera su propio dron, y deja intacto al que no tiene equivalencia', function () {
    $deTitularQueOpera = dtpDocumento('proveedor', DTP_PROVEEDOR_TERCERO_TITULAR_OPERA, 'selfie', 'aprobado');
    $dePropioSinEquivalencia = dtpDocumento('proveedor', DTP_PROVEEDOR_PROPIO, 'selfie', 'aprobado');

    // Sin la tabla de respaldo (la crea la migración del independiente), esta migración no hace nada: nunca rompe.
    expect(DB::table('ver_documentos')->find($deTitularQueOpera)->sujeto_tipo)->toBe('proveedor');

    // Crea `respaldo_ver_documentos_sujeto` (sin proveedores `independiente` en esta fixture, no mueve nada más).
    dtpMigracionDelIndependiente()->up();

    dtpMigracion()->up();

    $titular = DB::table('ver_documentos')->find($deTitularQueOpera);
    $propio = DB::table('ver_documentos')->find($dePropioSinEquivalencia);

    expect($titular->sujeto_tipo)->toBe('operador')->and($titular->sujeto_id)->toBe(DTP_OPERADOR_DEL_TITULAR)->and($titular->estado)->toBe('aprobado')
        ->and($propio->sujeto_tipo)->toBe('proveedor')->and($propio->sujeto_id)->toBe(DTP_PROVEEDOR_PROPIO);

    $respaldo = DB::table('respaldo_ver_documentos_sujeto')->where('documento_id', $deTitularQueOpera)->first();
    expect($respaldo->sujeto_tipo_anterior)->toBe('proveedor')->and($respaldo->sujeto_id_anterior)->toBe(DTP_PROVEEDOR_TERCERO_TITULAR_OPERA);
    expect(DB::table('respaldo_ver_documentos_sujeto')->where('documento_id', $dePropioSinEquivalencia)->exists())->toBeFalse();

    dtpMigracion()->down();

    $titular = DB::table('ver_documentos')->find($deTitularQueOpera);
    expect($titular->sujeto_tipo)->toBe('proveedor')->and($titular->sujeto_id)->toBe(DTP_PROVEEDOR_TERCERO_TITULAR_OPERA);
});
