<?php

use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Web\DronesController;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\SolicitudesController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;

/*
 * Saltos entre fichas del panel: las tarjetas de «Quiénes y qué» de la solicitud (con sus fotos y
 * permisos) y el memento de navegación (`origen.navegacion`): vuelta paso a paso, sin bucles, con
 * tope y solo a pantallas del propio panel.
 */

/** @var list<string> permisos que concede la autorización de la prueba */
function saltoPermisos(?array $nuevos = null): array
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
    Route::middleware(['web', 'origen.navegacion'])->get('/panel/_salto/{paso}', fn () => 'ok');
});

/** @return list<string> las etiquetas apiladas */
function saltoPila(): array
{
    return array_column(session('navegacion_pila', []), 'etiqueta');
}

function saltoHacia(int|string $destino, int|string $origen): string
{
    return "/panel/_salto/{$destino}?".http_build_query(['volver_a' => url("/panel/_salto/{$origen}"), 'volver_texto' => "P{$origen}"]);
}

test('tres saltos y tres vueltas desandan el camino paso a paso', function () {
    $this->get(saltoHacia(2, 1));
    $this->get(saltoHacia(3, 2));
    $this->get(saltoHacia(4, 3));
    expect(saltoPila())->toBe(['P1', 'P2', 'P3']);

    foreach ([[3, ['P1', 'P2']], [2, ['P1']], [1, []]] as [$paso, $queda]) {
        $this->get("/panel/_salto/{$paso}?_volver=1")->assertRedirect(url("/panel/_salto/{$paso}"));
        expect(saltoPila())->toBe($queda);
    }
});

test('saltar a una pantalla ya apilada, el Atrás del navegador y F5 no crean bucles ni duplican', function () {
    $this->get(saltoHacia(2, 1));
    $this->get(saltoHacia(3, 2));
    $this->get(saltoHacia(1, 3));
    expect(saltoPila())->toBe(['P3']);

    $this->get(saltoHacia(2, 1));
    $this->get(saltoHacia(3, 2));
    // Atrás del navegador a la pantalla 2 y F5 sobre ella.
    $this->get(saltoHacia(2, 1));
    $this->get(saltoHacia(2, 1));
    expect(saltoPila())->toBe(['P1']);
});

test('volver_a solo acepta pantallas del propio panel', function (string $url) {
    $this->get('/panel/_salto/2?'.http_build_query(['volver_a' => $url, 'volver_texto' => 'Fuera']))->assertOk();

    expect(saltoPila())->toBe([]);
})->with([
    'https://evil.example/panel/x', '//evil.example/panel', 'javascript:alert(1)', '/otra', '/panel/../otra', '/\\evil.example', 'http://localhost@evil.example/panel',
]);

test('la pila guarda como mucho 20 escalones', function () {
    foreach (range(1, 25) as $paso) {
        $this->get(saltoHacia($paso + 1, $paso));
    }

    expect(saltoPila())->toHaveCount(20)->and(saltoPila()[0])->toBe('P6');
});

function saltoEsquema(): int
{
    view()->share('errors', new ViewErrorBag);
    Esquema::migrar([
        'create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table', 'create_sol_clientes_table',
        'create_prv_proveedores_table', 'create_prv_operadores_table', 'create_flo_drones_table', 'create_flo_equipos_table',
        'create_flo_dron_fotos_table', 'create_neg_ofertas_table', 'create_neg_mensajes_table', 'create_sol_terreno_fotos_table',
        'create_sol_solicitud_cambios_estado_table', ...Esquema::PENALIZACIONES,
    ]);
    Ubicaciones::sembrar();

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, saltoPermisos(), true);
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

    $ahora = ['created_at' => now(), 'updated_at' => now()];
    $cliente = DB::table('sol_clientes')->insertGetId(['usuario_id' => 701, 'tipo' => 'persona', 'razon_social' => 'Agro San Rafael', 'telefono' => '70012345', 'estado' => 'aprobado', ...$ahora]);
    $terreno = DB::table('sol_terrenos')->insertGetId(['cliente_id' => $cliente, 'nombre' => 'La Esperanza', 'hectareas' => '100.0000', 'acceso_dificil' => false, ...$ahora]);
    DB::table('sol_terreno_fotos')->insert(['id' => 31, 'terreno_id' => $terreno, 'archivo' => 't.jpg', 'hash' => 'h', 'bytes' => 1, ...$ahora]);
    $proveedor = DB::table('prv_proveedores')->insertGetId(['tipo' => 'independiente', 'razon_social' => 'Vuelos del Norte', 'estado' => 'aprobado', ...$ahora]);
    $operador = DB::table('prv_operadores')->insertGetId(['proveedor_id' => $proveedor, 'usuario_id' => 702, 'estado' => 'aprobado', ...$ahora]);
    $dron = DB::table('flo_drones')->insertGetId(['dueno_proveedor_id' => $proveedor, 'operador_proveedor_id' => $proveedor, 'marca' => 'DJI', 'modelo' => 'T40', 'capacidad_tanque_l' => '40.00', 'estado' => 'aprobado', 'origen' => 'panel', ...$ahora]);
    DB::table('flo_dron_fotos')->insert(['id' => 41, 'dron_id' => $dron, 'archivo' => 'd.jpg', 'estado' => 'aprobada', ...$ahora]);
    $equipo = DB::table('flo_equipos')->insertGetId(['proveedor_id' => $proveedor, 'operador_id' => $operador, 'dron_id' => $dron, 'vigente_desde' => '2026-01-01', ...$ahora]);

    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $cliente, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80.0000', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'tipo_insumo' => 'liquido',
        'productos' => json_encode(['herbicida']), 'numero_aplicaciones' => 1, 'limpieza' => 'limpio', 'estado' => 'adjudicada',
        'proveedor_id' => $proveedor, 'equipo_id' => $equipo, ...$ahora,
    ]);
}

function saltoFicha(int $id): string
{
    test()->actingAs((new SecUser)->forceFill(['id' => 900, 'name' => 'Oficina']), 'interno');

    return app()->call([app(SolicitudesController::class), 'show'], [
        'request' => Request::create('/panel/solicitudes/'.$id),
        'solicitud' => SolicitudServicio::query()->findOrFail($id),
    ])->render();
}

test('la solicitud muestra las cuatro relaciones como tarjetas que saltan, con las fotos', function () {
    $id = saltoEsquema();
    saltoPermisos(['solicitudes.solicitud.ver', 'solicitudes.cliente.ver', 'proveedores.operador.ver', 'solicitudes.propiedad.ver', 'flota.dron.ver']);

    $html = saltoFicha($id);

    expect($html)->toContain('Quiénes y qué')->toContain('Agro San Rafael')->toContain('Vuelos del Norte')->toContain('La Esperanza')->toContain('DJI T40')
        ->toContain('panel/cuentas/propiedades/fotos/31/archivo')->toContain('panel/cuentas/drones/fotos/41/archivo')
        ->and(substr_count($html, 'ag-tarjeta-relacion--salto'))->toBe(4)
        ->and($html)->toContain('volver_texto=');
});

test('sin permiso sobre el destino la tarjeta se ve, pero no salta ni trae fotos', function () {
    $id = saltoEsquema();
    saltoPermisos(['solicitudes.solicitud.ver']);

    $html = saltoFicha($id);

    expect($html)->toContain('DJI T40')->toContain('La Esperanza')
        ->not->toContain('ag-tarjeta-relacion--salto')
        ->not->toContain('/archivo');
});

test('la ficha del dron salta a su operador y a los trabajos en que se usó', function () {
    $id = saltoEsquema();
    Esquema::migrar(['create_flo_dron_cambios_estado_table']);
    saltoPermisos(['flota.dron.ver', 'proveedores.operador.ver', 'solicitudes.solicitud.ver']);
    test()->actingAs((new SecUser)->forceFill(['id' => 900, 'name' => 'Oficina']), 'interno');

    $html = app()->call([app(DronesController::class), 'show'], [
        'request' => Request::create('/panel/cuentas/drones/1'),
        'dron' => Dron::query()->firstOrFail(),
    ])->render();

    $operador = DB::table('prv_operadores')->value('id');

    expect($html)->toContain("panel/cuentas/operadores/{$operador}?volver_a=")
        ->toContain("panel/solicitudes/{$id}?volver_a=")
        ->toContain('La Esperanza');
});
