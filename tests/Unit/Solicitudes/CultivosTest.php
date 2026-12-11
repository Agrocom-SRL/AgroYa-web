<?php

use App\Dominios\Solicitudes\Aplicacion\GestionarCultivos;
use App\Dominios\Solicitudes\Contratos\LecturaCultivos;
use App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo;
use App\Dominios\Solicitudes\Dominio\Excepciones\CultivoInvalido;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\GuardarCultivoRequest;
use Database\Seeders\Catalogo\CultivosSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sol_cultivos_table', 'agrega_categoria_a_sol_cultivos']);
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
        ->and(array_keys($lectura[0]))->toBe(['id', 'nombre', 'categoria'])
        ->and($lectura[0]['categoria'])->toBe('cultivo')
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

    expect(Cultivo::query()->count())->toBe(15);

    cultivos()->eliminar(Cultivo::query()->where('nombre', 'Chía')->firstOrFail());
    (new CultivosSeeder)->run();

    expect(Cultivo::query()->count())->toBe(14)
        ->and(Cultivo::withTrashed()->count())->toBe(15);
});

it('la siembra incluye pasto y potrero y la lectura del catálogo los entrega', function () {
    (new CultivosSeeder)->run();

    expect(array_column(app(LecturaCultivos::class)->activos(), 'nombre'))->toContain('Pasto')->toContain('Potrero');
});

it('la lectura entrega primero los cultivos y después las pasturas, por nombre dentro de cada grupo', function () {
    cultivos()->crear('Potrero', CategoriaDeCultivo::Pastura);
    cultivos()->crear('Soya');
    cultivos()->crear('Pasto', CategoriaDeCultivo::Pastura);
    cultivos()->crear('Arroz');

    $lectura = app(LecturaCultivos::class)->activos();

    expect(array_column($lectura, 'nombre'))->toBe(['Arroz', 'Soya', 'Pasto', 'Potrero'])
        ->and(array_column($lectura, 'categoria'))->toBe(['cultivo', 'cultivo', 'pastura', 'pastura']);
});

it('la siembra deja Pasto y Potrero como pastura y el resto como cultivo', function () {
    (new CultivosSeeder)->run();

    $porNombre = Cultivo::query()->get()->pluck('categoria', 'nombre')->map->value;

    expect($porNombre['Pasto'])->toBe('pastura')
        ->and($porNombre['Potrero'])->toBe('pastura')
        ->and($porNombre['Soya'])->toBe('cultivo')
        ->and($porNombre->filter(fn ($categoria) => $categoria === 'pastura')->count())->toBe(2);
});

it('la siembra corrige Pasto y Potrero que seguían como cultivo y no toca otras filas', function () {
    $pasto = Cultivo::query()->create(['nombre' => 'pasto', 'activo' => false]);
    $potrero = Cultivo::query()->create(['nombre' => 'Potrero', 'activo' => true]);
    $otro = Cultivo::query()->create(['nombre' => 'Soya', 'categoria' => CategoriaDeCultivo::Pastura, 'activo' => true]);

    (new CultivosSeeder)->run();
    (new CultivosSeeder)->run();

    expect($pasto->fresh()->categoria)->toBe(CategoriaDeCultivo::Pastura)
        ->and($pasto->fresh()->activo)->toBeFalse()
        ->and($potrero->fresh()->categoria)->toBe(CategoriaDeCultivo::Pastura)
        ->and($otro->fresh()->categoria)->toBe(CategoriaDeCultivo::Pastura)
        ->and(Cultivo::query()->whereRaw('lower(nombre) = ?', ['pasto'])->count())->toBe(1);
});

it('un cultivo nuevo nace como cultivo por defecto y la categoría se puede cambiar al editar', function () {
    $cultivo = cultivos()->crear('Frijol');

    expect($cultivo->fresh()->categoria)->toBe(CategoriaDeCultivo::Cultivo)
        ->and(cultivos()->renombrar($cultivo, 'Frijol', CategoriaDeCultivo::Pastura)->fresh()->categoria)->toBe(CategoriaDeCultivo::Pastura)
        ->and(cultivos()->renombrar($cultivo, 'Frijol')->fresh()->categoria)->toBe(CategoriaDeCultivo::Pastura);
});

it('lista filtrando por categoría', function () {
    cultivos()->crear('Soya');
    cultivos()->crear('Pasto', CategoriaDeCultivo::Pastura);

    expect(cultivos()->listar(null, 15, CategoriaDeCultivo::Pastura)->pluck('nombre')->all())->toBe(['Pasto'])
        ->and(cultivos()->listar(null)->count())->toBe(2);
});

it('el alta desde el panel exige una categoría válida', function () {
    $reglas = (new GuardarCultivoRequest)->rules();

    expect(Validator::make(['nombre' => 'Soya'], $reglas)->errors()->has('categoria'))->toBeTrue()
        ->and(Validator::make(['nombre' => 'Soya', 'categoria' => 'otra'], $reglas)->errors()->has('categoria'))->toBeTrue()
        ->and(Validator::make(['nombre' => 'Soya', 'categoria' => 'pastura'], $reglas)->passes())->toBeTrue();
});

it('cada categoría tiene su etiqueta visible en el idioma', function () {
    $textos = require lang_path('es/solicitudes.php');

    expect($textos['cultivos']['categorias'])->toBe(['cultivo' => 'Cultivos', 'pastura' => 'Pastos y potreros'])
        ->and(array_keys($textos['cultivos']['categorias']))->toBe(CategoriaDeCultivo::valores());
});

it('la migración de datos agrega Pasto, Potrero y Banana, no duplica y respeta lo borrado', function () {
    Cultivo::query()->create(['nombre' => 'POTRERO', 'categoria' => CategoriaDeCultivo::Cultivo, 'activo' => false]);
    $banana = Cultivo::query()->create(['nombre' => 'banana', 'activo' => true]);
    $banana->delete();

    Esquema::migrar(['completa_el_catalogo_de_cultivos']);
    Esquema::migrar(['completa_el_catalogo_de_cultivos']);

    $porNombre = Cultivo::withTrashed()->get()->keyBy(fn ($c) => mb_strtolower($c->nombre));

    expect(Cultivo::withTrashed()->count())->toBe(3)
        ->and($porNombre['pasto']->categoria)->toBe(CategoriaDeCultivo::Pastura)
        ->and($porNombre['pasto']->activo)->toBeTrue()
        ->and($porNombre['pasto']->created_at)->not->toBeNull()
        ->and($porNombre['potrero']->activo)->toBeFalse()
        ->and($porNombre['banana']->trashed())->toBeTrue();
});

it('la migración de datos en una base vacía deja Banana como cultivo y el endpoint la entrega', function () {
    Esquema::migrar(['completa_el_catalogo_de_cultivos']);

    $respuesta = $this->getJson('/api/catalogos/cultivos')->assertOk();
    $datos = collect($respuesta->json('cultivos'));
    $porNombre = $datos->pluck('categoria', 'nombre');

    expect($porNombre['Banana'])->toBe('cultivo')
        ->and($porNombre['Pasto'])->toBe('pastura')
        ->and($porNombre['Potrero'])->toBe('pastura');
});
