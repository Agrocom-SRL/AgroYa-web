<?php

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Verificacion\Aplicacion\CargarDocumento;
use App\Dominios\Verificacion\Aplicacion\ProcesarVencimientos;
use App\Dominios\Verificacion\Dominio\RequisitosDocumentales;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * La cédula de identidad no vence para ninguna cuenta (ADR 0100, punto 15 y fase F-G): ni la selfie, ni el
 * anverso ni el reverso de la cédula, ni el histórico `documento_identidad` tienen fecha de vencimiento. El
 * proceso diario de vencimientos, el estado documental y la carga de documentos lo respetan, sin borrar ni
 * tocar un `vence_en` que ya hubiera quedado grabado de antes (CLAUDE.md, invariante 15).
 */

uses(TestCase::class);

test('ningún tipo de este catálogo vence', function () {
    foreach (TipoDocumento::cases() as $tipo) {
        expect($tipo->vence())->toBeFalse();
    }
});

function cedulaMundo(): void
{
    // `create_prv_operadores_table`: un proveedor independiente es también su propio operador
    // ({@see \App\Dominios\Proveedores\Aplicacion\SujetosEquivalentes}), así que la tabla tiene que existir
    // aunque esta prueba no cargue ningún operador.
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_versiones_a_prv_documentos',
        'create_prv_cambios_estado_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('sec_usuarios')->insert(['id' => 1, 'name' => 'Tit', 'username' => 'tit', 'password' => 'x', 'type' => 'interno', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => 1, 'tipo' => 'independiente', 'razon_social' => 'P', 'documento_fiscal' => '1', 'telefono' => '1', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
}

test('un documento aprobado con vence_en en el pasado no avisa, no vence y no suspende', function () {
    cedulaMundo();

    $ahora = now();
    DB::table('ver_documentos')->insert([
        'sujeto_tipo' => 'proveedor',
        'sujeto_id' => 1,
        'tipo' => 'cedula_anverso',
        'archivo_ref' => 'x.jpg',
        'mime' => 'image/jpeg',
        'bytes' => 10,
        'estado' => 'aprobado',
        'vence_en' => now()->subYear()->toDateString(),
        'subido_por' => 1,
        'created_at' => $ahora,
        'updated_at' => $ahora,
    ]);

    $resumen = app(ProcesarVencimientos::class)->ejecutar();

    expect($resumen)->toBe(['avisos_30' => 0, 'avisos_7' => 0, 'vencidos' => 0, 'suspendidos' => 0]);

    $documento = Documento::query()->firstOrFail();
    expect($documento->estado->value)->toBe('aprobado')
        ->and($documento->aviso_30_en)->toBeNull()
        ->and($documento->aviso_7_en)->toBeNull();

    expect(DB::table('prv_proveedores')->where('id', 1)->value('estado'))->toBe('aprobado')
        ->and(DB::table('prv_cambios_estado')->count())->toBe(0);
});

test('un documento aprobado con vence_en en el pasado sigue contando como vigente: no falta', function () {
    $hoy = new DateTimeImmutable('2026-12-21');

    $faltantes = (new RequisitosDocumentales)->faltantes(TipoSujeto::Proveedor, [
        ['tipo' => 'selfie', 'estado' => 'aprobado', 'vence_en' => '2020-01-01'],
        ['tipo' => 'cedula_anverso', 'estado' => 'aprobado', 'vence_en' => '2020-01-01'],
        ['tipo' => 'cedula_reverso', 'estado' => 'aprobado', 'vence_en' => '2020-01-01'],
    ], $hoy);

    expect($faltantes)->toBe([]);
});

test('la carga de una cédula ignora vence_en: no lo graba aunque llegue una fecha, pasada o futura', function () {
    cedulaMundo();
    Storage::fake('local');

    $cargar = app(CargarDocumento::class);

    // `operador`: ya no existe documento con sujeto `proveedor` (decisión del dueño, 2026-12-22).
    $futuro = $cargar->ejecutar(TipoSujeto::Operador, 1, TipoDocumento::CedulaAnverso, UploadedFile::fake()->image('c.jpg', 900, 600), now()->addYear()->toDateString(), 1);
    expect($futuro->vence_en)->toBeNull();

    // Ni siquiera una fecha ya pasada rompe la carga: se ignora antes de mirar si ya venció.
    $pasado = $cargar->ejecutar(TipoSujeto::Operador, 1, TipoDocumento::CedulaReverso, UploadedFile::fake()->image('r.jpg', 900, 600), now()->subYear()->toDateString(), 1);
    expect($pasado->vence_en)->toBeNull();
});
