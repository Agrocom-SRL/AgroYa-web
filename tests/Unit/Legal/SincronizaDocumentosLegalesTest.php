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
 * La migración que pone al día los términos, la privacidad y la eliminación de cuenta (ADR 0103 y 0104): cambia solo
 * sus frases, en una versión nueva por documento, y nunca pisa lo que el administrador editó ni un borrador abierto.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar(['create_leg_documentos_table', 'create_leg_versiones_table', 'create_plt_bitacoras_table']);

    foreach (['leg_versiones', 'leg_documentos', 'plt_bitacoras'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['terminos', 'privacidad', 'eliminacion_cuenta'] as $clave) {
        LegDocumento::query()->create(['clave' => $clave, 'nombre' => $clave]);
    }

    $this->migracion = require database_path('migrations/2027_02_17_100000_sincroniza_documentos_legales_con_las_apps.php');
    $this->frases = (new ReflectionClass($this->migracion))->getConstant('FRASES');
    $this->contenido = fn (array $items): array => [
        'titulo' => 'Documento', 'introduccion' => [], 'secciones' => [['titulo' => 'Reglas', 'items' => $items]],
    ];
    $this->publicar = function (string $clave, array $items): LegVersion {
        $borrador = (new GuardarBorradorDeDocumento)->ejecutar($clave, ($this->contenido)($items));

        return (new PublicarVersionDeDocumento)->ejecutar($borrador->id, autorId: 1);
    };
    $this->vigente = fn (string $clave) => (new DocumentosLegalesPublicosEloquent)->vigente($clave);
});

test('publica una versión nueva de cada documento, conserva lo editado y no repite', function () {
    $anteriores = [];

    foreach ($this->frases as $clave => $frases) {
        $anteriores[$clave] = ($this->publicar)($clave, [...array_keys($frases), 'Texto propio del administrador.']);
    }

    $this->migracion->up();
    $this->migracion->up();

    expect(LegVersion::query()->count())->toBe(6);

    foreach ($this->frases as $clave => $frases) {
        expect(($this->vigente)($clave)->version)->not->toBe($anteriores[$clave]->version)
            ->and(($this->vigente)($clave)->contenido['secciones'][0]['items'])->toBe([...array_values($frases), 'Texto propio del administrador.'])
            ->and($anteriores[$clave]->fresh()->contenido['secciones'][0]['items'][0])->toBe(array_key_first($frases));
    }

    $this->migracion->down();

    foreach ($anteriores as $clave => $anterior) {
        expect(($this->vigente)($clave)->version)->toBe($anterior->version);
    }
});

test('no publica ni retira nada si las frases ya no están', function () {
    ($this->publicar)('terminos', ['Texto propio del administrador.']);

    $this->migracion->up();
    $this->migracion->down();

    expect(LegVersion::query()->count())->toBe(1);
});

test('un borrador abierto frena solo su documento', function () {
    $terminos = ($this->publicar)('terminos', array_keys($this->frases['terminos']));
    $privacidad = ($this->publicar)('privacidad', array_keys($this->frases['privacidad']));
    $borrador = (new GuardarBorradorDeDocumento)->ejecutar('terminos', ($this->contenido)(['En edición.']));

    $this->migracion->up();

    expect(($this->vigente)('terminos')->version)->toBe($terminos->version)
        ->and(($this->vigente)('privacidad')->version)->not->toBe($privacidad->version)
        ->and($borrador->fresh()->esBorrador())->toBeTrue()
        ->and($borrador->fresh()->contenido['secciones'][0]['items'])->toBe(['En edición.']);
});

test('el texto de respaldo ya trae las frases nuevas y ninguna anterior', function () {
    $textos = [
        'terminos' => json_encode(__('legal.terminos'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'privacidad' => json_encode(__('legal.privacidad'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'eliminacion_cuenta' => json_encode(__('sitio.eliminar_cuenta'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];

    foreach ($this->frases as $clave => $frases) {
        foreach ($frases as $anterior => $nueva) {
            expect($textos[$clave])->toContain($nueva)->not->toContain($anterior);
        }
    }
});
