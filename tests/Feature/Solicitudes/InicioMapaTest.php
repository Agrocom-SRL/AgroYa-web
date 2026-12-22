<?php

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Dominio\ColorDeCliente;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\InicioMapaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;

/*
 * Inicio › Mapas (ADR 0080): `GET /panel/inicio/mapa` y el GeoJSON de `GET /panel/inicio/mapa/datos` (solicitudes de todos los
 * estados menos borrador y propiedades, con el color del cliente), el proveedor de mapa y el permiso. Contra el esquema real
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

    mapaPermisos(['solicitudes.solicitud.ver']);
    $this->actingAs((new SecUser)->forceFill(['id' => 900, 'name' => 'Oficina']), 'interno');

    $this->clienteId = DB::table('sol_clientes')->insertGetId([
        'usuario_id' => 701, 'tipo' => 'persona', 'razon_social' => 'Agro San Rafael', 'telefono' => '70012345',
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
});

function mapaTerreno(int $clienteId, array $terreno = []): int
{
    return DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId, 'nombre' => 'La Esperanza', 'hectareas' => '100.0000', 'acceso_dificil' => false,
        'latitud' => '-17.7800000', 'longitud' => '-63.1800000',
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'municipio' => 'Warnes',
        'created_at' => now(), 'updated_at' => now(),
        ...$terreno,
    ]);
}

function mapaSolicitud(int $clienteId, int $terrenoId, array $solicitud = []): int
{
    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80.0000', 'cultivo' => 'Soya',
        'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'tipo_insumo' => 'liquido',
        'productos' => json_encode(['herbicida']), 'numero_aplicaciones' => 1, 'limpieza' => 'limpio',
        'estado' => 'abierta', 'monto_estimado' => '1210.00', 'fecha_limite' => '2026-12-20', 'publicada_en' => '2026-12-05 10:00:00',
        'created_at' => '2026-12-05 10:00:00', 'updated_at' => now(),
        ...$solicitud,
    ]);
}

test('devuelve solicitudes de todos los estados menos borrador, y una propiedad por terreno con coordenadas', function () {
    $terreno = mapaTerreno($this->clienteId);
    mapaTerreno($this->clienteId, ['nombre' => 'Sin punto', 'latitud' => null, 'longitud' => null]);
    mapaTerreno($this->clienteId, ['nombre' => 'La Loma']);
    foreach (['borrador', 'abierta', 'cancelada', 'finalizada'] as $estado) {
        mapaSolicitud($this->clienteId, $terreno, ['estado' => $estado]);
    }

    $json = $this->getJson('/panel/inicio/mapa/datos')->assertOk()->json();
    $porTipo = collect($json['features'])->groupBy('properties.tipo');

    expect($json['meta'])->toBe(['solicitudes' => 3, 'propiedades' => 2, 'limite' => InicioMapaController::LIMITE, 'truncado' => false])
        ->and($porTipo['solicitud']->pluck('properties.tono')->sort()->values()->all())->toBe(['accent', 'danger', 'success'])
        ->and($porTipo['propiedad']->pluck('properties.solicitudes')->sort()->values()->all())->toBe([0, 3]);
});

test('cada estado que el mapa dibuja tiene un tono distinto y no se repite ninguno', function () {
    $estados = array_filter(EstadoSolicitud::cases(), fn (EstadoSolicitud $e): bool => $e !== EstadoSolicitud::Borrador);
    $tonos = array_map(fn (EstadoSolicitud $e): string => $e->tonoDelMapa(), $estados);

    expect($estados)->toHaveCount(8)
        ->and(array_unique($tonos))->toHaveCount(8)
        ->and($tonos)->not->toContain('primary-2', 'distintivo-3') // alias del mismo azul que `info`
        ->and(EstadoSolicitud::Abierta->tonoDelMapa())->toBe('accent')
        ->and(EstadoSolicitud::Cancelada->tonoDelMapa())->toBe('danger')
        ->and(EstadoSolicitud::Finalizada->tonoDelMapa())->toBe('success');
});

test('la vista no ofrece el filtro de propiedades', function () {
    $this->get('/panel/inicio/mapa')->assertOk()->assertDontSee('__propiedades', false);
});

test('la solicitud trae lo del popup, sin color de cliente; la propiedad, su color y su ficha', function () {
    $terreno = mapaTerreno($this->clienteId);
    $id = mapaSolicitud($this->clienteId, $terreno);

    $features = collect($this->getJson('/panel/inicio/mapa/datos')->assertOk()->json('features'))->keyBy('properties.tipo');

    expect($features['solicitud']['geometry'])->toBe(['type' => 'Point', 'coordinates' => [-63.18, -17.78]])
        ->and($features['solicitud']['properties'])->toMatchArray([
            'id' => $id, 'cliente_id' => $this->clienteId, 'estado_codigo' => 'abierta',
            'cliente' => 'Agro San Rafael', 'cultivo' => 'Soya', 'propiedad' => 'La Esperanza',
            'ubicacion' => 'Warnes, Warnes, Santa Cruz', 'estado' => 'Abierta', 'hectareas' => '80,00',
            'monto' => 'Bs 1.210', 'fecha_limite' => '20/12/2026', 'url' => route('panel.solicitudes.show', $id),
        ])
        ->and($features['solicitud']['properties'])->not->toHaveKey('color_cliente')
        ->and($features['propiedad']['properties'])->toMatchArray([
            'color_cliente' => ColorDeCliente::de($this->clienteId), 'cliente' => 'Agro San Rafael', 'hectareas' => '100,00',
            'solicitudes' => 1, 'url' => route('panel.cuentas.clientes.show', $this->clienteId),
        ]);
});

test('usa Google con llave y Leaflet con aviso sin llave', function () {
    $fingir = function (?string $llave) {
        app()->instance(LecturaConfiguracion::class, new class($llave) implements LecturaConfiguracion
        {
            public function __construct(private ?string $llave) {}

            public function valor(string $clave): ?string
            {
                return $clave === 'mapas.google_maps_api_key' ? $this->llave : null;
            }
        });
    };

    $fingir('LLAVE-123');
    $this->get('/panel/inicio/mapa')->assertOk()->assertSee('data-proveedor="google"', false)->assertSee('data-google-key="LLAVE-123"', false);

    $fingir(null);
    $html = $this->get('/panel/inicio/mapa')->assertOk()->assertSee('data-proveedor="leaflet"', false)->getContent();
    expect($html)->not->toContain('data-google-key')->toContain('Falta la llave de Google Maps');
});

test('sin el permiso de ver solicitudes la página y los datos responden 403', function () {
    mapaPermisos([]);

    $this->get('/panel/inicio/mapa')->assertForbidden();
    $this->getJson('/panel/inicio/mapa/datos')->assertForbidden();
});

test('solicitud abierta urgente usa el tono de Abierta (no warning) y expone urgente=true', function () {
    $terreno = mapaTerreno($this->clienteId);
    mapaSolicitud($this->clienteId, $terreno, ['urgente' => true]);

    $solicitud = collect($this->getJson('/panel/inicio/mapa/datos')->assertOk()->json('features'))
        ->firstWhere('properties.tipo', 'solicitud');

    expect($solicitud['properties'])->toMatchArray([
        'estado_codigo' => 'abierta',
        'tono' => EstadoSolicitud::Abierta->tonoDelMapa(), // 'accent', no 'warning'
        'urgente' => true,
    ]);
});
