<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\DocumentosLegalesPublicosEloquent;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * La migración que publica los textos de «solo cliente y operador»: una versión nueva por documento con la fecha del
 * despliegue, sin publicar sobre lo editado en el panel ni tocar un borrador abierto. Y lo que los términos no dicen.
 */

uses(TestCase::class);

const SOLO_DOS_ROLES_DOCUMENTOS = ['terminos', 'privacidad', 'eliminacion_cuenta', 'preguntas_frecuentes'];

beforeEach(function () {
    Esquema::migrar(['create_leg_documentos_table', 'create_leg_versiones_table', 'create_plt_bitacoras_table']);

    foreach (['leg_versiones', 'leg_documentos', 'plt_bitacoras'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (SOLO_DOS_ROLES_DOCUMENTOS as $clave) {
        LegDocumento::query()->create(['clave' => $clave, 'nombre' => $clave]);
    }

    $this->migracion = require database_path('migrations/2027_03_06_100000_publica_los_documentos_de_solo_cliente_y_operador.php');
    $this->publicar = function (string $clave, int $autor = 0): LegVersion {
        $borrador = (new GuardarBorradorDeDocumento)->ejecutar($clave, ['titulo' => 'Anterior', 'introduccion' => [], 'secciones' => []]);

        return (new PublicarVersionDeDocumento)->ejecutar($borrador->id, $autor, '2026-01-01');
    };
    $this->vigente = fn (string $clave) => (new DocumentosLegalesPublicosEloquent)->vigente($clave);
});

test('publica una versión nueva de cada documento con la fecha del día, no repite y se revierte', function () {
    $anteriores = [];

    foreach (SOLO_DOS_ROLES_DOCUMENTOS as $clave) {
        $anteriores[$clave] = ($this->publicar)($clave);
    }

    Carbon::setTestNow('2027-04-15 10:00:00');
    $this->migracion->up();
    $this->migracion->up();

    expect(LegVersion::query()->count())->toBe(8);

    foreach (SOLO_DOS_ROLES_DOCUMENTOS as $clave) {
        expect(($this->vigente)($clave)->vigenteDesde)->toBe('2027-04-15')
            ->and(($this->vigente)($clave)->contenido['titulo'])->not->toBe('Anterior')
            ->and($anteriores[$clave]->fresh()->contenido['titulo'])->toBe('Anterior');
    }

    $this->migracion->down();
    Carbon::setTestNow();

    foreach ($anteriores as $clave => $anterior) {
        expect(($this->vigente)($clave)->version)->toBe($anterior->version);
    }
});

test('lo editado en el panel queda como borrador sin publicar y un borrador abierto no se toca', function () {
    $editado = ($this->publicar)('terminos', 7);
    $conBorrador = ($this->publicar)('privacidad');
    $abierto = (new GuardarBorradorDeDocumento)->ejecutar('privacidad', ['titulo' => 'En edición', 'introduccion' => [], 'secciones' => []]);

    $this->migracion->up();
    $this->migracion->up();

    expect(($this->vigente)('terminos')->version)->toBe($editado->version)
        ->and(LegDocumento::query()->where('clave', 'terminos')->first()->versiones()->borradores()->count())->toBe(1)
        ->and(($this->vigente)('privacidad')->version)->toBe($conBorrador->version)
        ->and($abierto->fresh()->contenido['titulo'])->toBe('En edición');

    $this->migracion->down();

    expect(LegVersion::query()->borradores()->pluck('id')->all())->toBe([$abierto->id])
        ->and(($this->vigente)('terminos')->version)->toBe($editado->version);
});

test('los términos no explican que un operador tomó otro trabajo', function () {
    $foto = json_decode((string) file_get_contents(database_path('datos/legal_2027_03_06.json')), true);

    foreach ([__('legal.terminos'), $foto['terminos']] as $terminos) {
        $texto = mb_strtolower((string) json_encode($terminos, JSON_UNESCAPED_UNICODE));

        expect($texto)->toContain('puede retirar una oferta cuando el operador ya no está disponible')
            ->not->toContain('demás ofertas')
            ->not->toContain('trabajo a la vez')
            ->not->toContain('tomó otro trabajo');
    }
});
