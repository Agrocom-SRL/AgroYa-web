<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\DocumentosLegalesPublicosEloquent;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * La migración que corrige quién marca «Trabajo terminado» en los términos publicados (ADR 0102): cambia solo
 * esas frases, en una versión nueva, y nunca pisa lo que el administrador editó.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar(['create_leg_documentos_table', 'create_leg_versiones_table', 'create_plt_bitacoras_table']);

    foreach (['leg_versiones', 'leg_documentos', 'plt_bitacoras'] as $tabla) {
        DB::table($tabla)->delete();
    }

    LegDocumento::query()->create(['clave' => 'terminos', 'nombre' => 'Términos y condiciones']);

    $this->migracion = require database_path('migrations/2027_02_14_100000_corrige_quien_marca_trabajo_terminado_en_terminos.php');
    $this->contenido = fn (string ...$items): array => [
        'titulo' => 'Términos', 'introduccion' => [], 'secciones' => [['titulo' => 'Reglas', 'items' => $items]],
    ];
    $this->publicar = function (array $contenido): LegVersion {
        $borrador = (new GuardarBorradorDeDocumento)->ejecutar('terminos', $contenido);

        return (new PublicarVersionDeDocumento)->ejecutar($borrador->id, autorId: 1);
    };
    $this->vigente = fn () => (new DocumentosLegalesPublicosEloquent)->vigente('terminos');
});

test('publica una versión nueva con las tres frases y conserva lo editado por el administrador', function () {
    $anterior = ($this->publicar)(($this->contenido)(
        'Cuando el cliente marca el servicio como terminado, el monto final es el acordado.',
        'Cuando el servicio termina, el cliente lo marca como terminado en la app, y desde ese momento se abre el plazo para calificar y, si hace falta, para reclamar.',
        'Una vez que el cliente marca el servicio como terminado ya no se rescinde: se abre un reclamo.',
        'Texto propio del administrador.',
    ));

    $this->migracion->up();
    $this->migracion->up();

    expect(LegVersion::query()->count())->toBe(2)
        ->and(($this->vigente)()->version)->not->toBe($anterior->version)
        ->and(($this->vigente)()->contenido['secciones'][0]['items'])->toBe([
            'Cuando el operador marca el trabajo como terminado, el monto final es el acordado.',
            'Cuando el trabajo termina, el operador lo marca como terminado en la app. Desde ese momento el chat queda solo para leer y se abre el plazo para calificar y, si hace falta, para reclamar.',
            'Una vez que el operador marca el trabajo como terminado ya no se rescinde: se abre un reclamo.',
            'Texto propio del administrador.',
        ])
        ->and($anterior->fresh()->contenido['secciones'][0]['items'][0])->toContain('el cliente marca');

    $this->migracion->down();
    expect(($this->vigente)()->version)->toBe($anterior->version);
});

test('no publica nada si las frases ya no están', function () {
    ($this->publicar)(($this->contenido)('Texto propio del administrador.'));

    $this->migracion->up();
    $this->migracion->down();

    expect(LegVersion::query()->count())->toBe(1);
});

test('con un borrador abierto no lo pisa ni publica', function () {
    $publicada = ($this->publicar)(($this->contenido)('Una vez que el cliente marca el servicio como terminado ya no se rescinde.'));
    $borrador = (new GuardarBorradorDeDocumento)->ejecutar('terminos', ($this->contenido)('En edición.'));

    $this->migracion->up();

    expect(($this->vigente)()->version)->toBe($publicada->version)
        ->and($borrador->fresh()->esBorrador())->toBeTrue()
        ->and($borrador->fresh()->contenido['secciones'][0]['items'])->toBe(['En edición.']);
});
