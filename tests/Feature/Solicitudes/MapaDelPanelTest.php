<?php

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Dominio\NombreDeMunicipio;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\MapaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;

/*
 * Mapa del panel (ADR 0069): `GET /panel/mapa` y el GeoJSON de `GET /panel/mapa/datos` con sus filtros (grupos de estado,
 * ubicación, municipio normalizado, fechas y área visible), el límite con aviso y el permiso. Contra el esquema real
 * (SQLite en memoria); la autorización del panel se sustituye por una que concede los permisos de la prueba.
 */

/** @var list<string> permisos que concede la autorización de la prueba */
function mapaPermisos(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();
    $this->withoutMiddleware();

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_sol_clientes_table',
    ]);
    Ubicaciones::sembrar();

    foreach (['sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, mapaPermisos(), true);
        }

        public function cascara(Request $request): array
        {
            return [
                'menu' => [], 'roles' => [], 'rolActivoId' => 1, 'activeRoleLabel' => 'Administrador', 'userName' => 'Oficina',
                'tema' => 'light', 'zonaHoraria' => 'America/La_Paz', 'notifications' => [], 'menuBadges' => [], 'version' => 'test',
            ];
        }

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function primerDestinoVisible(Request $request): string
        {
            return '/panel';
        }
    });

    mapaPermisos(['solicitudes.solicitud.ver']);
    $this->actingAs((new SecUser)->forceFill(['id' => 900, 'name' => 'Oficina']), 'interno');

    $this->clienteId = DB::table('sol_clientes')->insertGetId([
        'usuario_id' => 701, 'tipo' => 'persona', 'razon_social' => 'Agro San Rafael', 'telefono' => '70012345',
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
});

/** @param  array<string, mixed>  $terreno  @param  array<string, mixed>  $solicitud */
function mapaSolicitud(int $clienteId, array $terreno = [], array $solicitud = []): int
{
    $terrenoId = DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId, 'nombre' => 'La Esperanza', 'hectareas' => '100.0000', 'acceso_dificil' => false,
        'latitud' => '-17.7800000', 'longitud' => '-63.1800000',
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'municipio' => 'Warnes',
        'created_at' => now(), 'updated_at' => now(),
        ...$terreno,
    ]);

    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80.0000', 'cultivo' => 'Soya',
        'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'tipo_insumo' => 'liquido',
        'productos' => json_encode(['herbicida']), 'numero_aplicaciones' => 1, 'limpieza' => 'limpio',
        'estado' => 'abierta', 'publicada_en' => '2026-12-05 10:00:00',
        'created_at' => '2026-12-05 10:00:00', 'updated_at' => now(),
        ...$solicitud,
    ]);
}

/** @param  array<string, mixed>  $consulta  @return list<int> */
function mapaIds(array $consulta = []): array
{
    $respuesta = test()->getJson('/panel/mapa/datos?'.http_build_query($consulta))->assertOk();

    return collect($respuesta->json('features'))->pluck('properties.id')->sort()->values()->all();
}

test('devuelve un GeoJSON de puntos con lo que muestra el popup', function () {
    $id = mapaSolicitud($this->clienteId);

    $respuesta = $this->getJson('/panel/mapa/datos')->assertOk();

    expect($respuesta->json('type'))->toBe('FeatureCollection')
        ->and($respuesta->json('meta'))->toBe(['cantidad' => 1, 'limite' => MapaController::LIMITE, 'truncado' => false])
        ->and($respuesta->json('features.0.geometry'))->toBe(['type' => 'Point', 'coordinates' => [-63.18, -17.78]])
        ->and($respuesta->json('features.0.properties'))->toMatchArray([
            'id' => $id, 'titulo' => 'La Esperanza', 'cliente' => 'Agro San Rafael', 'municipio' => 'Warnes',
            'provincia' => 'Warnes', 'departamento' => 'Santa Cruz', 'estado' => 'Abierta', 'grupo' => 'solicitudes',
            'hectareas' => '80,00', 'fecha' => '05/12/2026',
            'url' => route('panel.solicitudes.show', $id),
            'google_maps' => 'https://www.google.com/maps/search/?api=1&query=-17.7800000,-63.1800000',
        ]);
});

test('por defecto muestra solicitudes, en proceso y terminados; el borrador y las canceladas quedan fuera', function () {
    $ids = [];
    foreach (['borrador', 'abierta', 'con_ofertas', 'adjudicada', 'en_ejecucion', 'en_reclamo', 'finalizada', 'calificada', 'cancelada'] as $estado) {
        $ids[$estado] = mapaSolicitud($this->clienteId, [], ['estado' => $estado]);
    }

    $esperados = collect($ids)->except(['borrador', 'cancelada'])->sort()->values()->all();

    expect(mapaIds())->toBe($esperados)
        ->and(mapaIds(['grupos' => ['canceladas']]))->toBe([$ids['cancelada']])
        ->and(mapaIds(['grupos' => ['solicitudes']]))->toBe([$ids['abierta'], $ids['con_ofertas']])
        ->and(mapaIds(['grupos' => ['en_proceso']]))->toBe([$ids['adjudicada'], $ids['en_ejecucion'], $ids['en_reclamo']])
        ->and(mapaIds(['grupos' => ['terminados']]))->toBe([$ids['finalizada'], $ids['calificada']])
        ->and(mapaIds(['grupos' => ['solicitudes', 'canceladas']]))->toBe([$ids['abierta'], $ids['con_ofertas'], $ids['cancelada']]);
});

test('una solicitud cuyo terreno no tiene latitud y longitud no sale en el mapa', function () {
    mapaSolicitud($this->clienteId, ['latitud' => null, 'longitud' => null]);
    $con = mapaSolicitud($this->clienteId);

    expect(mapaIds())->toBe([$con]);
});

test('filtra por departamento y por provincia, y la provincia ajena al departamento es 422', function () {
    $santaCruz = mapaSolicitud($this->clienteId);
    $cochabamba = mapaSolicitud($this->clienteId, ['departamento_codigo' => '03', 'provincia_codigo' => '0301']);
    $andres = mapaSolicitud($this->clienteId, ['provincia_codigo' => '0701']);

    expect(mapaIds(['departamento_codigo' => '03']))->toBe([$cochabamba])
        ->and(mapaIds(['departamento_codigo' => '07']))->toBe([$santaCruz, $andres])
        ->and(mapaIds(['departamento_codigo' => '07', 'provincia_codigo' => '0701']))->toBe([$andres]);

    $this->getJson('/panel/mapa/datos?'.http_build_query(['departamento_codigo' => '03', 'provincia_codigo' => '0701']))
        ->assertStatus(422)->assertJsonValidationErrors('provincia_codigo');
    $this->getJson('/panel/mapa/datos?departamento_codigo=99')->assertStatus(422)->assertJsonValidationErrors('departamento_codigo');
});

test('el municipio se compara sin mayúsculas, acentos ni espacios de más', function () {
    $a = mapaSolicitud($this->clienteId, ['municipio' => 'Concepción']);
    $b = mapaSolicitud($this->clienteId, ['municipio' => '  CONCEPCION ']);
    $c = mapaSolicitud($this->clienteId, ['municipio' => 'concepción  del  norte']);
    $otro = mapaSolicitud($this->clienteId, ['municipio' => 'Warnes']);

    expect(mapaIds(['municipio' => 'concepcion']))->toBe([$a, $b])
        ->and(mapaIds(['municipio' => 'CONCEPCIÓN']))->toBe([$a, $b])
        ->and(mapaIds(['municipio' => 'Concepcion del Norte']))->toBe([$c])
        ->and(mapaIds(['municipio' => 'warnes']))->toBe([$otro])
        ->and(mapaIds(['municipio' => 'no existe']))->toBe([]);
});

test('el municipio de la solicitud congelada sirve cuando el terreno no lo trae', function () {
    $id = mapaSolicitud($this->clienteId, ['municipio' => null], ['municipio' => 'Cotoca']);

    expect(mapaIds(['municipio' => 'cotoca']))->toBe([$id]);
});

test('la lista de municipios sale sin repetidos normalizados', function () {
    mapaSolicitud($this->clienteId, ['municipio' => 'Concepción']);
    mapaSolicitud($this->clienteId, ['municipio' => ' CONCEPCION']);
    mapaSolicitud($this->clienteId, ['municipio' => 'Warnes']);
    mapaSolicitud($this->clienteId, ['municipio' => 'Borrador'], ['estado' => 'borrador']);

    $vista = $this->get('/panel/mapa')->assertOk();

    expect($vista->viewData('municipios'))->toBe([
        ['clave' => 'concepcion', 'nombre' => 'Concepción'],
        ['clave' => 'warnes', 'nombre' => 'Warnes'],
    ]);
});

test('filtra por el rango de fechas de publicación, con los extremos incluidos', function () {
    $a = mapaSolicitud($this->clienteId, [], ['publicada_en' => '2026-12-01 08:00:00']);
    $b = mapaSolicitud($this->clienteId, [], ['publicada_en' => '2026-12-05 23:30:00']);
    $c = mapaSolicitud($this->clienteId, [], ['publicada_en' => '2026-12-09 00:10:00']);

    expect(mapaIds(['desde' => '2026-12-05']))->toBe([$b, $c])
        ->and(mapaIds(['hasta' => '2026-12-05']))->toBe([$a, $b])
        ->and(mapaIds(['desde' => '2026-12-02', 'hasta' => '2026-12-08']))->toBe([$b]);

    $this->getJson('/panel/mapa/datos?desde=2026-12-09&hasta=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('hasta');
    $this->getJson('/panel/mapa/datos?desde=05/12/2026')->assertStatus(422)->assertJsonValidationErrors('desde');
});

test('el bbox deja solo lo que cae dentro del área visible', function () {
    $dentro = mapaSolicitud($this->clienteId, ['latitud' => '-17.7800000', 'longitud' => '-63.1800000']);
    $borde = mapaSolicitud($this->clienteId, ['latitud' => '-17.9000000', 'longitud' => '-63.3000000']);
    $fuera = mapaSolicitud($this->clienteId, ['latitud' => '-16.5000000', 'longitud' => '-68.1500000']);

    expect(mapaIds(['bbox' => '-63.5,-18,-63,-17.5']))->toBe([$dentro, $borde])
        ->and(mapaIds(['bbox' => '-69,-17,-68,-16']))->toBe([$fuera])
        ->and(mapaIds(['bbox' => '-63.25,-17.85,-63.1,-17.7']))->toBe([$dentro])
        ->and(mapaIds(['bbox' => '10,10,11,11']))->toBe([]);
});

test('un bbox mal formado es 422', function (string $bbox) {
    $this->getJson('/panel/mapa/datos?'.http_build_query(['bbox' => $bbox]))->assertStatus(422)->assertJsonValidationErrors('bbox');
})->with(['faltan valores' => '1,2,3', 'no son números' => 'a,b,c,d', 'latitud fuera de rango' => '-63,-100,-62,-17', 'mínimo mayor que máximo' => '-62,-17,-63,-18', 'longitud fuera de rango' => '-200,-18,-63,-17']);

test('un grupo desconocido es 422', function () {
    $this->getJson('/panel/mapa/datos?grupos[]=otro')->assertStatus(422)->assertJsonValidationErrors('grupos.0');
});

test('pasado el límite corta y avisa que quedaron solicitudes fuera', function () {
    $ids = [];
    foreach (range(1, MapaController::LIMITE + 2) as $n) {
        $ids[] = mapaSolicitud($this->clienteId);
    }

    $respuesta = $this->getJson('/panel/mapa/datos')->assertOk();

    expect($respuesta->json('meta'))->toBe(['cantidad' => MapaController::LIMITE, 'limite' => MapaController::LIMITE, 'truncado' => true])
        // Se queda con las más recientes.
        ->and(collect($respuesta->json('features'))->pluck('properties.id')->min())->toBe($ids[2]);
});

test('sin el permiso de ver solicitudes la página y los datos responden 403, también con filtros inválidos', function () {
    mapaPermisos([]);
    mapaSolicitud($this->clienteId);

    $this->get('/panel/mapa')->assertForbidden();
    $this->getJson('/panel/mapa/datos')->assertForbidden();
    $this->getJson('/panel/mapa/datos?bbox=basura')->assertForbidden();
});

test('la página trae el mapa, los filtros y los textos para el JS', function () {
    mapaSolicitud($this->clienteId);

    $html = $this->get('/panel/mapa')->assertOk()->getContent();

    expect($html)->toContain('data-ag-mapa-solicitudes')
        ->and($html)->toContain('Mapa de solicitudes')
        ->and($html)->toContain('Buscar en esta área')
        ->and($html)->toContain('data-url-datos="'.route('panel.mapa.datos').'"')
        ->and($html)->toContain('Ver en Google Maps')
        ->and($html)->toContain('Canceladas');
});

test('la clave del municipio ignora mayúsculas, acentos y espacios', function () {
    expect(NombreDeMunicipio::clave('  SAN  José de Chiquitos '))->toBe('san jose de chiquitos')
        ->and(NombreDeMunicipio::clave(null))->toBe('')
        ->and(NombreDeMunicipio::limpio('  Santa   Cruz '))->toBe('Santa Cruz');
});
