<?php

use App\Dominios\Compartido\Dominio\CentroideDeGeometria;
use App\Dominios\Solicitudes\Aplicacion\GestionarTerrenos;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CrearTerrenoRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\TerrenoResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * La propiedad del cliente con lo que la app pide al registrarla (`POST /api/terrenos`):
 * limpieza del terreno (HU-73), la ubicación
 * marcada con un punto GeoJSON y la idempotencia por `uuid_cliente` (invariante 1).
 * Contra el ESQUEMA REAL (las migraciones, en SQLite en memoria) y el caso de uso real.
 */

uses(TestCase::class);

const TERRENO_USUARIO_ANA = 401;
const TERRENO_USUARIO_BETO = 402;

function terrenosEsquema(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_terreno_fotos_table',
        'create_sol_solicitudes_servicio_table',
    ]);

    foreach (['sol_terreno_fotos', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach ([TERRENO_USUARIO_ANA, TERRENO_USUARIO_BETO] as $usuario) {
        DB::table('sol_clientes')->insert([
            'usuario_id' => $usuario, 'tipo' => 'persona', 'razon_social' => "Cliente {$usuario}", 'telefono' => '70000000',
            'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

/**
 * @param  array<string, mixed>  $datos
 * @return array<string, list<string>>
 */
function erroresDeLaPropiedad(array $datos): array
{
    $peticion = CrearTerrenoRequest::create('/api/terrenos', 'POST', $datos);

    return Validator::make($datos, $peticion->rules())->errors()->toArray();
}

beforeEach(fn () => terrenosEsquema());

test('la propiedad acepta un punto, la limpieza del catálogo y no exige la distancia que mandan las apps viejas', function () {
    $base = ['nombre' => 'La Esperanza', 'hectareas' => '40'];

    expect(erroresDeLaPropiedad([...$base, 'geometria' => ['type' => 'Point', 'coordinates' => [-63.1821, -17.7833]], 'limpieza' => 'algunos_obstaculos', 'uuid_cliente' => (string) Str::uuid()]))->toBe([])
        ->and(erroresDeLaPropiedad([...$base, 'limpieza' => 'limpio']))->toBe([])
        ->and(erroresDeLaPropiedad([...$base, 'limpieza' => 'muchos_obstaculos', 'distancia_hacienda_km' => 0]))->toBe([])
        ->and(erroresDeLaPropiedad([...$base, 'distancia_hacienda_km' => '-1.234']))->toBe([]);
});

test('lo que ya existía sigue igual: un polígono y un terreno sin los campos nuevos son válidos', function () {
    $poligono = ['type' => 'Polygon', 'coordinates' => [[[-63.18, -17.78], [-63.17, -17.78], [-63.17, -17.77], [-63.18, -17.78]]]];

    expect(erroresDeLaPropiedad(['nombre' => 'Lote', 'hectareas' => '10']))->toBe([])
        ->and(erroresDeLaPropiedad(['nombre' => 'Lote', 'hectareas' => '10', 'geometria' => $poligono]))->toBe([]);
});

test('rechaza una limpieza fuera del catálogo y una geometría desconocida', function () {
    $base = ['nombre' => 'Lote', 'hectareas' => '10'];

    expect(erroresDeLaPropiedad([...$base, 'limpieza' => 'pocos_obstaculos']))->toHaveKey('limpieza')
        ->and(erroresDeLaPropiedad([...$base, 'geometria' => ['type' => 'LineString', 'coordinates' => [[0, 0], [1, 1]]]]))->toHaveKey('geometria.type')
        ->and(erroresDeLaPropiedad([...$base, 'uuid_cliente' => 'no-es-uuid']))->toHaveKey('uuid_cliente');
});

test('un punto necesita longitud y latitud dentro de su rango', function () {
    $base = ['nombre' => 'Lote', 'hectareas' => '10'];

    expect(erroresDeLaPropiedad([...$base, 'geometria' => ['type' => 'Point', 'coordinates' => [-63.18]]]))->toHaveKey('geometria.coordinates')
        ->and(erroresDeLaPropiedad([...$base, 'geometria' => ['type' => 'Point', 'coordinates' => [-63.18, -17.78, 5]]]))->toHaveKey('geometria.coordinates')
        ->and(erroresDeLaPropiedad([...$base, 'geometria' => ['type' => 'Point', 'coordinates' => [-190, -17.78]]]))->toHaveKey('geometria.coordinates.0')
        ->and(erroresDeLaPropiedad([...$base, 'geometria' => ['type' => 'Point', 'coordinates' => [-63.18, 95]]]))->toHaveKey('geometria.coordinates.1');
});

test('registrar guarda limpieza y punto, y el recurso los devuelve', function () {
    $uuid = (string) Str::uuid();

    [$terreno, $creado] = app(GestionarTerrenos::class)->registrar(TERRENO_USUARIO_ANA, [
        'uuid_cliente' => $uuid,
        'nombre' => 'La Esperanza',
        'hectareas' => '40',
        'geometria' => ['type' => 'Point', 'coordinates' => [-63.1821, -17.7833]],
        'limpieza' => 'algunos_obstaculos',
    ]);

    $json = (new TerrenoResource($terreno))->resolve();

    expect($creado)->toBeTrue()
        ->and($json['uuid_cliente'])->toBe($uuid)
        ->and($json['limpieza'])->toBe('algunos_obstaculos')
        ->and($json)->not->toHaveKey('distancia_hacienda_km')
        ->and($json['geometria'])->toBe(['type' => 'Point', 'coordinates' => [-63.1821, -17.7833]])
        ->and($json['acceso_dificil'])->toBeFalse();
});

test('un terreno sin los campos nuevos se registra como antes y los devuelve nulos', function () {
    [$terreno, $creado] = app(GestionarTerrenos::class)->registrar(TERRENO_USUARIO_ANA, ['nombre' => 'Lote', 'hectareas' => '10']);

    $json = (new TerrenoResource($terreno))->resolve();

    expect($creado)->toBeTrue()
        ->and($json['uuid_cliente'])->toBeNull()
        ->and($json['limpieza'])->toBeNull()
        ->and(DB::table('sol_terrenos')->count())->toBe(1);
});

test('reintentar con el mismo uuid_cliente devuelve el mismo terreno y no crea otro (invariante 1)', function () {
    $datos = ['uuid_cliente' => (string) Str::uuid(), 'nombre' => 'Lote', 'hectareas' => '10', 'limpieza' => 'limpio'];
    $terrenos = app(GestionarTerrenos::class);

    [$primero] = $terrenos->registrar(TERRENO_USUARIO_ANA, $datos);
    [$segundo, $creado] = $terrenos->registrar(TERRENO_USUARIO_ANA, $datos);
    [$tercero] = $terrenos->registrar(TERRENO_USUARIO_ANA, $datos);

    expect($creado)->toBeFalse()
        ->and($segundo->id)->toBe($primero->id)
        ->and($tercero->id)->toBe($primero->id)
        ->and(DB::table('sol_terrenos')->count())->toBe(1);
});

test('el uuid_cliente de otro cliente no se reutiliza ni revela ese terreno', function () {
    $datos = ['uuid_cliente' => (string) Str::uuid(), 'nombre' => 'Lote', 'hectareas' => '10'];
    app(GestionarTerrenos::class)->registrar(TERRENO_USUARIO_ANA, $datos);

    try {
        app(GestionarTerrenos::class)->registrar(TERRENO_USUARIO_BETO, $datos);
        $this->fail('Debió rechazar el uuid de otro cliente.');
    } catch (SolicitudInvalida $excepcion) {
        expect($excepcion->esAjeno)->toBeFalse()->and($excepcion->campo)->toBe('uuid_cliente');
    }

    expect(DB::table('sol_terrenos')->count())->toBe(1);
});

test('editar un terreno cambia la limpieza pero nunca su uuid_cliente', function () {
    $uuid = (string) Str::uuid();
    $terrenos = app(GestionarTerrenos::class);
    [$terreno] = $terrenos->registrar(TERRENO_USUARIO_ANA, ['uuid_cliente' => $uuid, 'nombre' => 'Lote', 'hectareas' => '10', 'limpieza' => 'limpio']);

    $editado = $terrenos->actualizar(TERRENO_USUARIO_ANA, $terreno->id, ['uuid_cliente' => (string) Str::uuid(), 'limpieza' => 'muchos_obstaculos', 'distancia_hacienda_km' => '3']);

    expect($editado->uuid_cliente)->toBe($uuid)
        ->and($editado->limpieza?->value)->toBe('muchos_obstaculos');
});

test('la comunidad ya no se pide: una app vieja que la envía no recibe error, no se guarda y la respuesta no la trae', function () {
    $datos = ['nombre' => 'La Esperanza', 'hectareas' => '40', 'comunidad' => 'Los Álamos'];

    expect(erroresDeLaPropiedad($datos))->toBe([])
        ->and(CrearTerrenoRequest::create('/api/terrenos', 'POST', $datos)->rules())->not->toHaveKey('comunidad');

    [$terreno] = app(GestionarTerrenos::class)->registrar(TERRENO_USUARIO_ANA, $datos);

    expect($terreno->fresh()->comunidad)->toBeNull()
        ->and((new TerrenoResource($terreno))->resolve())->not->toHaveKey('comunidad');
});

test('latitud y longitud siguen a la geometría al crear, al editarla y al quitarla', function () {
    $casos = app(GestionarTerrenos::class);
    $terreno = $casos->crear(TERRENO_USUARIO_ANA, ['nombre' => 'Lote', 'hectareas' => '10', 'geometria' => ['type' => 'Point', 'coordinates' => [-63.1821, -17.7833]]]);

    expect((float) $terreno->latitud)->toBe(-17.7833)->and((float) $terreno->longitud)->toBe(-63.1821);

    $poligono = ['type' => 'Polygon', 'coordinates' => [[[-63.0, -17.0], [-62.0, -17.0], [-62.0, -16.0], [-63.0, -16.0], [-63.0, -17.0]]]];
    $editado = $casos->actualizar(TERRENO_USUARIO_ANA, $terreno->id, ['geometria' => $poligono]);
    expect((float) $editado->latitud)->toBe(-16.6)->and((float) $editado->longitud)->toBe(-62.6);

    $otroCampo = $casos->actualizar(TERRENO_USUARIO_ANA, $terreno->id, ['nombre' => 'Otro']);
    expect((float) $otroCampo->latitud)->toBe(-16.6);

    $sin = $casos->actualizar(TERRENO_USUARIO_ANA, $terreno->id, ['geometria' => null]);
    expect($sin->latitud)->toBeNull()->and($sin->longitud)->toBeNull();

    expect($casos->crear(TERRENO_USUARIO_ANA, ['nombre' => 'Sin mapa', 'hectareas' => '5'])->latitud)->toBeNull();
});

test('el mercado devuelve el mismo centro que se guarda en el terreno', function () {
    $geometria = ['type' => 'Polygon', 'coordinates' => [[[-63.0, -17.0], [-62.0, -17.0], [-62.0, -16.0], [-63.0, -16.0], [-63.0, -17.0]]]];
    $terreno = (app(GestionarTerrenos::class))->crear(TERRENO_USUARIO_ANA, ['nombre' => 'Lote', 'hectareas' => '10', 'geometria' => $geometria]);
    $centro = CentroideDeGeometria::de($terreno->geometria);

    expect(round($centro['latitud'], 7))->toBe((float) $terreno->latitud)
        ->and(round($centro['longitud'], 7))->toBe((float) $terreno->longitud);
});

test('la migración rellena los terrenos que ya existían y se puede repetir', function () {
    DB::table('sol_terrenos')->delete();
    $cliente = DB::table('sol_clientes')->value('id');
    $fila = fn (string $nombre, ?array $geometria) => [
        'cliente_id' => $cliente, 'nombre' => $nombre, 'hectareas' => 1, 'geometria' => $geometria === null ? null : json_encode($geometria),
        'created_at' => now(), 'updated_at' => now(),
    ];
    DB::table('sol_terrenos')->insert([
        $fila('punto', ['type' => 'Point', 'coordinates' => [-63.5, -17.5]]),
        $fila('nulo', null),
        $fila('raro', ['type' => 'LineString', 'coordinates' => [[0, 0]]]),
    ]);

    Esquema::migrar(['agrega_latitud_y_longitud_a_sol_terrenos']);
    Esquema::migrar(['agrega_latitud_y_longitud_a_sol_terrenos']);

    $punto = DB::table('sol_terrenos')->where('nombre', 'punto')->first();
    expect((float) $punto->latitud)->toBe(-17.5)->and((float) $punto->longitud)->toBe(-63.5)
        ->and(DB::table('sol_terrenos')->where('nombre', '!=', 'punto')->whereNotNull('latitud')->count())->toBe(0);
});
