<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\HuellaDelBorrador;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Dominio\Excepciones\BorradorCambiado;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use App\Dominios\Legal\Infraestructura\Http\FormularioLegal;
use App\Dominios\Seguridad\Contratos\CuentasPorContacto;
use App\Dominios\Seguridad\Contratos\DatosPublicosEmpresa;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar(['create_leg_documentos_table', 'create_leg_versiones_table', 'create_plt_bitacoras_table']);

    foreach (['leg_versiones', 'leg_documentos', 'plt_bitacoras'] as $tabla) {
        DB::table($tabla)->delete();
    }

    LegDocumento::query()->create(['clave' => 'terminos', 'nombre' => 'Términos']);
});

function huellaActual(): string
{
    return HuellaDelBorrador::de(LegDocumento::query()->where('clave', 'terminos')->firstOrFail());
}

function borradorDe(string $titulo): array
{
    return ['titulo' => $titulo, 'introduccion' => [], 'secciones' => []];
}

it('el proveedor de servicios conserva los enlaces de las dos ramas', function () {
    expect(app()->bound(DatosPublicosEmpresa::class))->toBeTrue()
        ->and(app()->bound(CuentasPorContacto::class))->toBeTrue();
});

it('no deja que una segunda pestaña pise el borrador sin avisar', function () {
    $guardar = new GuardarBorradorDeDocumento;
    $abierta = huellaActual();

    $guardar->ejecutar('terminos', borradorDe('A'), $abierta);

    expect(fn () => $guardar->ejecutar('terminos', borradorDe('B'), $abierta))->toThrow(BorradorCambiado::class);
    expect(LegVersion::query()->sole()->contenido['titulo'])->toBe('A');

    $guardar->ejecutar('terminos', borradorDe('B'), huellaActual());
    expect(LegVersion::query()->sole()->contenido['titulo'])->toBe('B');
});

it('no publica un borrador distinto del que se revisó', function () {
    $guardar = new GuardarBorradorDeDocumento;
    $version = $guardar->ejecutar('terminos', borradorDe('A'), huellaActual());
    $revisada = huellaActual();
    $guardar->ejecutar('terminos', borradorDe('B'), $revisada);

    $publicar = new PublicarVersionDeDocumento;
    expect(fn () => $publicar->ejecutar($version->id, autorId: 1, huella: $revisada))->toThrow(BorradorCambiado::class);
    expect($version->fresh()->publicada_en)->toBeNull();

    $publicar->ejecutar($version->id, autorId: 1, huella: huellaActual());
    expect($version->fresh()->publicada_en)->not->toBeNull();
});

it('rechaza un envío sin huella', function () {
    expect(fn () => (new GuardarBorradorDeDocumento)->ejecutar('terminos', borradorDe('A'), ''))
        ->toThrow(BorradorCambiado::class);
});

it('lista lo que cambia respecto de la versión vigente y los marcadores que faltan', function () {
    $anterior = ['titulo' => 'T', 'introduccion' => [':titular y :sitio_empresa'], 'secciones' => [
        ['titulo' => 'A', 'parrafos' => ['de :titular']],
        ['titulo' => 'B', 'parrafos' => ['b']],
        ['titulo' => 'C', 'parrafos' => ['c']],
    ]];
    $nuevo = ['titulo' => 'T', 'introduccion' => [':titular y :sitio_empresa'], 'secciones' => [
        ['titulo' => 'C', 'parrafos' => ['c']],
        ['titulo' => 'A', 'parrafos' => ['de Agrocom']],
        ['titulo' => 'D'],
        ['titulo' => 'E'],
    ]];

    $cambios = FormularioLegal::cambios($anterior, $nuevo, [':titular', ':sitio', ':sitio_empresa']);

    expect($cambios['modificadas'])->toBe(['A'])
        ->and($cambios['agregadas'])->toBe(['D', 'E'])
        ->and($cambios['quitadas'])->toBe(['B'])
        ->and($cambios['orden'])->toBeTrue()
        ->and($cambios['cabecera'])->toBeFalse()
        ->and($cambios['marcadores'])->toBe([':titular' => 1]);
});

it('una sección renombrada sale como modificada aunque se haya quitado otra', function () {
    $anterior = ['titulo' => 'T', 'secciones' => [
        ['titulo' => 'A', 'parrafos' => ['texto que se va']],
        ['titulo' => 'B', 'parrafos' => ['el cliente publica una solicitud con su precio']],
    ]];
    $nuevo = ['titulo' => 'T', 'secciones' => [
        ['titulo' => 'B nueva', 'parrafos' => ['el cliente publica una solicitud con su precio']],
    ]];

    $cambios = FormularioLegal::cambios($anterior, $nuevo, [':titular']);

    expect($cambios['modificadas'])->toBe(['B nueva'])
        ->and($cambios['quitadas'])->toBe(['A'])
        ->and($cambios['agregadas'])->toBe([]);
});
