<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Web\DronesController;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\SolicitudesController;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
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

/** Como una tarjeta dibujada a la profundidad actual (o a la que se indique). */
function saltoHacia(string $destino, string $origen, int|string|null $profundidad = null): string
{
    $profundidad ??= RecordarOrigenNavegacion::profundidad();

    return "/panel/_salto/{$destino}?".http_build_query(['volver_a' => url("/panel/_salto/{$origen}"), 'volver_texto' => $origen, 'volver_p' => $profundidad]);
}

function saltoRecorrido(): void
{
    foreach ([['cli', 'sol2'], ['pro', 'cli'], ['sol2', 'pro'], ['ope', 'sol2'], ['dro', 'ope']] as [$destino, $origen]) {
        test()->get(saltoHacia($destino, $origen));
    }
}

test('un recorrido que repite fichas se desanda exactamente, paso a paso', function () {
    saltoRecorrido();
    expect(saltoPila())->toBe(['sol2', 'cli', 'pro', 'sol2', 'ope']);

    foreach (['ope', 'sol2', 'pro', 'cli', 'sol2'] as $indice => $paso) {
        $quedan = 4 - $indice;
        $this->get("/panel/_salto/{$paso}?_volver=".($quedan + 1))->assertRedirect(url("/panel/_salto/{$paso}?volver_p={$quedan}"));
        expect(saltoPila())->toBe(array_slice(['sol2', 'cli', 'pro', 'sol2', 'ope'], 0, $quedan));
        // F5 sobre la pantalla a la que se volvió, aunque sea una ficha repetida.
        $this->get("/panel/_salto/{$paso}?volver_p={$quedan}");
        expect(saltoPila())->toHaveCount($quedan);
    }
});

test('el Atrás del navegador y otra tarjeta, o un salto del rastro, devuelven la pila a su punto', function () {
    saltoRecorrido();
    // Atrás hasta la propiedad (dibujada con dos pasos detrás) y otra tarjeta.
    $this->get(saltoHacia('dro', 'pro', 2));
    expect(saltoPila())->toBe(['sol2', 'cli', 'pro']);

    $this->get('/panel/_salto/cli?_volver=2');
    expect(saltoPila())->toBe(['sol2']);
});

test('F5 sobre la pantalla aterrizada no duplica, y el Atrás hasta la primera pantalla vacía la pila', function () {
    $url = saltoHacia('cli', 'sol2');
    $this->get($url);
    $this->get($url);
    expect(saltoPila())->toBe(['sol2']);

    $this->get('/panel/_salto/sol2');
    expect(saltoPila())->toBe([]);
});

test('sin una profundidad válida el acceso se apila arriba, sin repetir el tope', function (string $profundidad) {
    $this->get(saltoHacia('cli', 'sol2'));
    $this->get(saltoHacia('pro', 'cli', $profundidad));
    $this->get(saltoHacia('pro', 'cli', $profundidad));

    expect(saltoPila())->toBe(['sol2', 'cli']);
})->with(['', 'abc', '-1', '99']);

test('volver_a solo acepta pantallas del propio panel', function (string $url) {
    $this->get('/panel/_salto/2?'.http_build_query(['volver_a' => $url, 'volver_texto' => 'Fuera']))->assertOk();

    expect(saltoPila())->toBe([]);
})->with([
    'https://evil.example/panel/x', '//evil.example/panel', 'javascript:alert(1)', '/otra', '/panel/../otra', '/\\evil.example', 'http://localhost@evil.example/panel',
]);

test('la pila guarda como mucho 20 escalones, también con revisitas, y las profundidades no se desfasan', function () {
    foreach (range(1, 25) as $paso) {
        $this->get(saltoHacia($paso % 2 === 0 ? 'a' : 'b', $paso % 2 === 0 ? 'b' : 'a'));
    }

    expect(saltoPila())->toHaveCount(20)->and(RecordarOrigenNavegacion::profundidad())->toBe(25);

    $this->get(saltoHacia('c', 'viejo', 22));
    expect(saltoPila())->toHaveCount(18)->and(RecordarOrigenNavegacion::profundidad())->toBe(23);
});

function saltoEsquema(): int
{
    view()->share('errors', new ViewErrorBag);
    Esquema::migrar([
        'create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table', 'create_sol_clientes_table',
        'create_prv_proveedores_table', 'create_prv_operadores_table', 'create_flo_drones_table', 'create_flo_equipos_table',
        'create_flo_dron_fotos_table', 'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas', 'create_neg_mensajes_table', 'create_sol_terreno_fotos_table',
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
    $cliente = DB::table('sol_clientes')->insertGetId(['usuario_id' => 701, 'nombre' => 'Agro San Rafael', 'telefono' => '70012345', 'estado' => 'aprobado', ...$ahora]);
    $terreno = DB::table('sol_terrenos')->insertGetId(['cliente_id' => $cliente, 'nombre' => 'La Esperanza', 'hectareas' => '100.0000', 'acceso_dificil' => false, ...$ahora]);
    DB::table('sol_terreno_fotos')->insert(['id' => 31, 'terreno_id' => $terreno, 'archivo' => 't.jpg', 'hash' => 'h', 'bytes' => 1, ...$ahora]);
    $proveedor = DB::table('prv_proveedores')->insertGetId(['tipo' => 'independiente', 'nombre' => 'Vuelos del Norte', 'estado' => 'aprobado', ...$ahora]);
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

test('los trabajos cortados en 15 dicen el total real y llevan al listado filtrado', function () {
    $id = saltoEsquema();
    Esquema::migrar(['create_flo_dron_cambios_estado_table']);
    saltoPermisos(['flota.dron.ver', 'proveedores.operador.ver', 'solicitudes.solicitud.ver', 'solicitudes.cliente.ver', 'solicitudes.propiedad.ver']);
    test()->actingAs((new SecUser)->forceFill(['id' => 900, 'name' => 'Oficina']), 'interno');
    $fila = (array) DB::table('sol_solicitudes_servicio')->find($id);
    unset($fila['id'], $fila['uuid_cliente_activo']);

    foreach (range(1, 40) as $n) {
        DB::table('sol_solicitudes_servicio')->insert([...$fila, 'uuid_cliente' => (string) Str::uuid()]);
    }

    $html = app()->call([app(DronesController::class), 'show'], [
        'request' => Request::create('/panel/cuentas/drones/1'),
        'dron' => Dron::query()->firstOrFail(),
    ])->render();

    expect($html)->toContain('Ver todas (41)')->toMatch('#panel/solicitudes\?dron=1&amp;volver_a=#');

    foreach (['dron' => 1, 'operador' => 1, 'cliente' => 1, 'propiedad' => 1] as $clave => $valor) {
        $listado = app()->call([app(SolicitudesController::class), 'index'], ['request' => Request::create('/panel/solicitudes', 'GET', [$clave => $valor])])->getData();

        expect($listado['solicitudes']->total())->toBe(41)->and($listado['relacion']['clave'])->toBe($clave);
    }

    $ajeno = app()->call([app(SolicitudesController::class), 'index'], ['request' => Request::create('/panel/solicitudes', 'GET', ['dron' => 999])])->getData();
    expect($ajeno['solicitudes']->total())->toBe(0);
});

test('las fotos y adjuntos del panel no escriben la sesión y las páginas sí', function () {
    $sinEscritura = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($ruta) => in_array('sesion.solo-lectura', $ruta->gatherMiddleware(), true))
        ->map(fn ($ruta) => $ruta->getName())->sort()->values()->all();

    expect($sinEscritura)->toBe([
        'panel.cuentas.drones.foto', 'panel.cuentas.propiedades.foto', 'panel.reportes-chat.foto',
        'panel.solicitudes.avance', 'panel.soporte.archivo', 'panel.verificacion.documentos.archivo',
    ]);

    Route::middleware(['web', 'sesion.solo-lectura'])->get('/panel/_foto', function () {
        session()->put('navegacion_pila', 'vieja');

        return 'ok';
    });
    Route::middleware('web')->get('/panel/_pagina', function () {
        session()->put('navegacion_pila', 'nueva');

        return 'ok';
    });
    $guardada = fn (): string => (string) session()->getHandler()->read(session()->getId());

    $this->get('/panel/_pagina');
    $id = session()->getId();
    $this->withCookie(session()->getName(), $id)->get('/panel/_foto')->assertOk();

    expect(session()->getId())->toBe($id)->and($guardada())->toContain('nueva')->not->toContain('vieja');
});

test('una foto del panel sigue negada sin sesión y sin permiso', function (string $url) {
    saltoEsquema();
    // El documento se resuelve por el modelo de la ruta: sin su tabla, el permiso se mira igual.
    Route::bind('documento', fn () => new Documento);

    $this->get($url)->assertRedirect(route('login.form'));

    saltoPermisos([]);
    $this->withoutMiddleware([ExigirCambioDeContrasena::class, ResolverRolActivo::class])
        ->actingAs((new SecUser)->forceFill(['id' => 900, 'name' => 'Oficina']), 'interno')
        ->get($url)->assertForbidden();
})->with([
    '/panel/cuentas/propiedades/fotos/31/archivo', '/panel/cuentas/drones/fotos/41/archivo', '/panel/reportes-chat/1/fotos/1',
    '/panel/solicitudes/avances/1/archivo', '/panel/soporte/adjuntos/1/archivo', '/panel/verificacion/documentos/1/archivo',
]);

test('una ruta de solo lectura no reenvía la cookie de sesión salvo que el id cambie', function () {
    Route::middleware(['web', 'sesion.solo-lectura'])->get('/panel/_foto', fn () => 'ok');
    Route::middleware(['web', 'sesion.solo-lectura'])->get('/panel/_foto-que-ingresa', function () {
        session()->migrate(true);

        return 'ok';
    });
    Route::middleware('web')->get('/panel/_pagina', fn () => 'ok');
    $cookie = session()->getName();

    $this->get('/panel/_pagina')->assertCookie($cookie);
    $id = session()->getId();

    $this->withCookie($cookie, $id)->get('/panel/_foto')->assertOk()->assertCookieMissing($cookie);
    $this->withCookie($cookie, $id)->get('/panel/_foto-que-ingresa')->assertOk()->assertCookie($cookie);
});

test('una ruta con block() resuelve su candado de sesión', function () {
    Route::middleware('web')->get('/panel/_bloqueada', fn () => 'ok')->block();

    $this->get('/panel/_bloqueada')->assertOk();
});

test('«Inicio» reinicia la pila como un listado', function () {
    Route::middleware(['web', 'origen.navegacion'])->get('/panel/_inicio', fn () => 'ok')->name('panel.dashboard');
    Route::getRoutes()->refreshNameLookups();
    $this->get(saltoHacia('cli', 'sol2'));

    $this->get('/panel/_inicio');

    expect(saltoPila())->toBe([]);
});

test('un filtro de relación que no es un entero positivo se ignora', function (mixed $valor) {
    saltoEsquema();
    saltoPermisos(['solicitudes.solicitud.ver', 'solicitudes.cliente.ver', 'flota.dron.ver']);
    test()->actingAs((new SecUser)->forceFill(['id' => 900, 'name' => 'Oficina']), 'interno');

    foreach (['cliente', 'dron'] as $clave) {
        $listado = app()->call([app(SolicitudesController::class), 'index'], ['request' => Request::create('/panel/solicitudes', 'GET', [$clave => $valor])])->getData();

        expect($listado['relacion'])->toBeNull()->and($listado['solicitudes']->total())->toBe(1);
    }
})->with([[['abc']], "1' or 1=1", '-1', '0', '1.5']);
