<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Dominio\Excepciones\VersionYaPublicada;
use App\Dominios\Legal\Infraestructura\DocumentosLegalesPublicosEloquent;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Documentos legales versionados (ADR 0099 punto 7): publicar crea una versión nueva sin tocar la anterior,
 * y la vigente es siempre la última publicada.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar(['create_leg_documentos_table', 'create_leg_versiones_table', 'create_plt_bitacoras_table']);

    foreach (['leg_versiones', 'leg_documentos', 'plt_bitacoras'] as $tabla) {
        DB::table($tabla)->delete();
    }
});

test('guardar un borrador dos veces seguidas actualiza el mismo borrador, no crea dos', function () {
    $documento = LegDocumento::query()->create(['clave' => 'terminos', 'nombre' => 'Términos y condiciones']);

    $guardar = new GuardarBorradorDeDocumento;
    $v1 = $guardar->ejecutar('terminos', ['titulo' => 'Primero', 'introduccion' => [], 'secciones' => []]);
    $v2 = $guardar->ejecutar('terminos', ['titulo' => 'Segundo', 'introduccion' => [], 'secciones' => []]);

    expect($v2->id)->toBe($v1->id);
    expect($v2->fresh()->contenido['titulo'])->toBe('Segundo');
    expect(LegVersion::query()->where('documento_id', $documento->id)->count())->toBe(1);
});

test('publicar crea una versión inmutable sin tocar la anterior, y vigente es la última publicada', function () {
    LegDocumento::query()->create(['clave' => 'terminos', 'nombre' => 'Términos y condiciones']);

    $guardar = new GuardarBorradorDeDocumento;
    $publicar = new PublicarVersionDeDocumento;
    $lector = new DocumentosLegalesPublicosEloquent;

    $v1 = $guardar->ejecutar('terminos', ['titulo' => 'Versión uno', 'introduccion' => [], 'secciones' => []]);
    $publicar->ejecutar($v1->id, autorId: 1, vigenteDesde: '2026-01-01');

    expect($lector->vigente('terminos')?->version)->toBe($v1->version);
    expect($lector->vigente('terminos')?->contenido['titulo'])->toBe('Versión uno');

    // Un borrador nuevo no toca la versión ya publicada.
    $v2 = $guardar->ejecutar('terminos', ['titulo' => 'Versión dos', 'introduccion' => [], 'secciones' => []]);
    expect($v2->id)->not->toBe($v1->id);
    expect($v2->version)->not->toBe($v1->version);
    expect($lector->vigente('terminos')?->version)->toBe($v1->version);
    expect($v1->fresh()->contenido['titulo'])->toBe('Versión uno');

    // Publicar la nueva la vuelve vigente; la primera sigue intacta.
    $publicar->ejecutar($v2->id, autorId: 1, vigenteDesde: '2026-02-01');
    expect($lector->vigente('terminos')?->version)->toBe($v2->version);
    expect($v1->fresh()->contenido['titulo'])->toBe('Versión uno');
    expect($v1->fresh()->publicada_en)->not->toBeNull();

    // Una versión ya publicada no se vuelve a publicar ni a editar.
    expect(fn () => $publicar->ejecutar($v1->id, autorId: 1))->toThrow(VersionYaPublicada::class);
    expect(fn () => $guardar->editar($v1->id, ['titulo' => 'otra cosa']))->toThrow(VersionYaPublicada::class);
});

test('un documento sin ninguna versión publicada no tiene vigente', function () {
    LegDocumento::query()->create(['clave' => 'soporte', 'nombre' => 'Soporte']);

    expect((new DocumentosLegalesPublicosEloquent)->vigente('soporte'))->toBeNull();
});
