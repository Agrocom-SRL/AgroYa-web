<?php

use App\Dominios\Solicitudes\Aplicacion\GestionarCultivos;
use App\Dominios\Solicitudes\Contratos\LecturaCultivos;
use App\Dominios\Solicitudes\Dominio\Excepciones\CultivoInvalido;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;
use Database\Seeders\Catalogo\CultivosSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Catálogo de cultivos que la app del cliente sugiere (panel + GET /api/catalogos/cultivos): la lectura
 * entrega solo los activos por nombre; crear y renombrar exigen un nombre único entre los no borrados
 * (sin distinguir mayúsculas); desactivar conserva la fila y eliminar la borra lógicamente y libera el
 * nombre; la siembra es idempotente y no resucita lo que el administrador eliminó. Contra el esquema
 * real (la migración, en SQLite en memoria) y los casos de uso reales.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sol_cultivos_table']);
    DB::table('sol_cultivos')->delete();
});

function cultivos(): GestionarCultivos
{
    return app(GestionarCultivos::class);
}

it('lee solo los cultivos activos, ordenados por nombre', function () {
    cultivos()->crear('Trigo');
    cultivos()->crear('arroz');
    cultivos()->crear('Maíz');
    $inactivo = cultivos()->crear('Chía');
    cultivos()->cambiarActivo($inactivo, false);
    cultivos()->eliminar(cultivos()->crear('Papa'));

    $lectura = app(LecturaCultivos::class)->activos();

    expect(array_column($lectura, 'nombre'))->toBe(['arroz', 'Maíz', 'Trigo'])
        ->and(array_keys($lectura[0]))->toBe(['id', 'nombre'])
        ->and($lectura[0]['id'])->toBeInt();
});

it('crea un cultivo activo con el nombre normalizado', function () {
    $cultivo = cultivos()->crear('  Caña   de azúcar ');

    expect($cultivo->nombre)->toBe('Caña de azúcar')
        ->and($cultivo->activo)->toBeTrue();
});

it('rechaza un nombre repetido sin distinguir mayúsculas, al crear y al renombrar', function () {
    cultivos()->crear('Soya');
    $maiz = cultivos()->crear('Maíz');

    expect(fn () => cultivos()->crear('SOYA'))->toRechazarCon(CultivoInvalido::class, 'solicitudes.cultivos.errores.nombre_repetido')
        ->and(fn () => cultivos()->renombrar($maiz, ' soya '))->toRechazarCon(CultivoInvalido::class, 'solicitudes.cultivos.errores.nombre_repetido');
});

it('renombrar un cultivo con su propio nombre no choca consigo mismo', function () {
    $soya = cultivos()->crear('Soya');

    expect(cultivos()->renombrar($soya, 'SOYA')->nombre)->toBe('SOYA');
});

it('rechaza un nombre vacío o de más de 80 caracteres', function () {
    expect(fn () => cultivos()->crear('   '))->toRechazarCon(CultivoInvalido::class, 'solicitudes.cultivos.errores.nombre_vacio')
        ->and(fn () => cultivos()->crear(str_repeat('a', 81)))->toRechazarCon(CultivoInvalido::class, 'solicitudes.cultivos.errores.nombre_largo');
});

it('desactivar conserva la fila y sigue ocupando el nombre', function () {
    $soya = cultivos()->crear('Soya');
    cultivos()->cambiarActivo($soya, false);

    expect(Cultivo::query()->find($soya->id)->activo)->toBeFalse()
        ->and(fn () => cultivos()->crear('Soya'))->toRechazarCon(CultivoInvalido::class, 'solicitudes.cultivos.errores.nombre_repetido');
});

it('eliminar es un borrado lógico que libera el nombre sin duplicar filas vivas', function () {
    $viejo = cultivos()->crear('Soya');
    cultivos()->eliminar($viejo);

    $nuevo = cultivos()->crear('Soya');

    expect(Cultivo::withTrashed()->where('id', $viejo->id)->first()->trashed())->toBeTrue()
        ->and($nuevo->id)->not->toBe($viejo->id)
        ->and(Cultivo::query()->count())->toBe(1);
});

it('el índice parcial rechaza el duplicado aunque se salte el caso de uso', function () {
    cultivos()->crear('Soya');

    expect(fn () => DB::table('sol_cultivos')->insert(['nombre' => 'SOYA', 'activo' => true, 'created_at' => now(), 'updated_at' => now()]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('lista con búsqueda por nombre', function () {
    foreach (['Soya', 'Maíz', 'Girasol'] as $nombre) {
        cultivos()->crear($nombre);
    }

    expect(cultivos()->listar(null)->pluck('nombre')->all())->toBe(['Girasol', 'Maíz', 'Soya'])
        ->and(cultivos()->listar('SOY')->pluck('nombre')->all())->toBe(['Soya'])
        ->and(cultivos()->listar('100%')->isEmpty())->toBeTrue();
});

it('la siembra trae los cultivos de Bolivia, es idempotente y respeta lo que el administrador eliminó', function () {
    (new CultivosSeeder)->run();
    (new CultivosSeeder)->run();

    expect(Cultivo::query()->count())->toBe(14);

    cultivos()->eliminar(Cultivo::query()->where('nombre', 'Chía')->firstOrFail());
    (new CultivosSeeder)->run();

    expect(Cultivo::query()->count())->toBe(13)
        ->and(Cultivo::withTrashed()->count())->toBe(14);
});

it('la siembra incluye pasto y potrero y la lectura del catálogo los entrega', function () {
    (new CultivosSeeder)->run();

    expect(array_column(app(LecturaCultivos::class)->activos(), 'nombre'))->toContain('Pasto')->toContain('Potrero');
});
