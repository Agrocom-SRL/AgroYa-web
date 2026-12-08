<?php

use App\Dominios\Compartido\Aplicacion\PaginaPorCursor;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Api\NotificacionesController;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Aplicacion\ClienteDeLaCuenta;
use App\Dominios\Solicitudes\Aplicacion\CompletarListadoDeSolicitudes;
use App\Dominios\Solicitudes\Aplicacion\GestionarContactos;
use App\Dominios\Solicitudes\Aplicacion\GestionarTerrenos;
use App\Dominios\Solicitudes\Aplicacion\ListarSolicitudesDelCliente;
use App\Dominios\Solicitudes\Aplicacion\ResumirSolicitudesDelCliente;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\SolicitudServicioResource;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\Soporte\Ubicaciones;
use Tests\TestCase;

/*
 * Paginación por cursor de las listas de la API (`cursor` y `limite`): primera página, siguiente con
 * `siguiente_cursor`, fin (nulo), alcance por cuenta y compatibilidad (sin parámetros, la lista completa de
 * siempre). Más el `resumen` y los datos por fila de `GET /api/solicitudes`. Contra el ESQUEMA REAL
 * (las migraciones, en SQLite en memoria) y los casos de uso reales. Las ofertas y el chat se prueban en
 * `Negociacion/NegociacionTest.php`, que tiene su mundo.
 */

uses(TestCase::class);

const PAG_ANA = 801;
const PAG_BETO = 802;

function pagMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_terreno_fotos_table',
        'create_sol_solicitudes_servicio_table',
        ...Esquema::PROPUESTAS,
        'create_sol_solicitud_cambios_estado_table',
        'create_sol_cliente_cambios_estado_table',
        'create_flo_drones_table',
        'create_prv_proveedores_table',
        'create_sol_cliente_contactos_table',
        'create_neg_ofertas_table',
        'create_neg_cancelaciones_table',
        'create_neg_mensajes_table',
        'create_neg_preferencias_table',
        'create_flo_dron_fotos_table',
        'create_cal_calificaciones_table',
        'create_ntf_notificaciones_table',
    ]);
    Ubicaciones::sembrar();

    foreach (['ntf_notificaciones', 'cal_calificaciones', 'neg_ofertas', 'sol_cliente_contactos', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terreno_fotos', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }
    Carbon::setTestNow('2026-12-10 09:00:00');
}

/** @return int cliente_id */
function pagCliente(int $usuario): int
{
    return DB::table('sol_clientes')->insertGetId([
        'usuario_id' => $usuario, 'tipo' => 'persona', 'razon_social' => "Cliente {$usuario}", 'telefono' => '70012345',
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function pagTerreno(int $clienteId, string $nombre): int
{
    return DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId, 'nombre' => $nombre, 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false,
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @param  array<string, mixed>  $cambios */
function pagSolicitud(int $clienteId, int $terrenoId, string $estado, array $cambios = []): int
{
    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terrenoId, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80.0000', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'estado' => $estado,
        'precio_ha_propuesto' => '125.0000', 'created_at' => now(), 'updated_at' => now(), ...$cambios,
    ]);
}

afterEach(function () {
    Carbon::setTestNow();
});

test('el cursor es opaco, ida y vuelta, y uno ajeno o roto es un 422', function () {
    pagMundo();

    $cursor = PaginaPorCursor::codificar(['Lote B', 12]);

    expect(PaginaPorCursor::decodificar($cursor))->toBe(['Lote B', 12])
        ->and(PaginaPorCursor::decodificar(null))->toBeNull()
        ->and(fn () => PaginaPorCursor::decodificar('esto no es un cursor'))->toThrow(ValidationException::class)
        ->and(fn () => PaginaPorCursor::decodificar(rtrim(strtr(base64_encode('{"a":1}'), '+/', '-_'), '=')))->toThrow(ValidationException::class);
});

test('el límite por defecto es 20, el máximo 50 y fuera de rango no valida', function () {
    $valida = fn (array $consulta): bool => Validator::make($consulta, PaginaPorCursor::reglas())->passes();

    expect(PaginaPorCursor::limite([]))->toBe(20)
        ->and(PaginaPorCursor::limite(['limite' => '7']))->toBe(7)
        ->and(PaginaPorCursor::pedida([]))->toBeFalse()
        ->and(PaginaPorCursor::pedida(['limite' => '5']))->toBeTrue()
        ->and(PaginaPorCursor::pedida(['cursor' => 'x']))->toBeTrue()
        ->and($valida(['limite' => '50']))->toBeTrue()
        ->and($valida(['limite' => '51']))->toBeFalse()
        ->and($valida(['limite' => '0']))->toBeFalse()
        ->and($valida(['limite' => 'muchos']))->toBeFalse();
});

test('los terrenos pagan por nombre sin repetir ni saltar, terminan en nulo y sin parámetros vienen todos', function () {
    pagMundo();
    $ana = pagCliente(PAG_ANA);
    $beto = pagCliente(PAG_BETO);
    foreach (['Lote E', 'Lote B', 'Lote D', 'Lote A', 'Lote C'] as $nombre) {
        pagTerreno($ana, $nombre);
    }
    pagTerreno($ana, 'Lote B');
    pagTerreno($beto, 'Ajeno');
    $terrenos = app(GestionarTerrenos::class);

    $primera = $terrenos->listarPaginado(PAG_ANA, 4, null);
    $segunda = $terrenos->listarPaginado(PAG_ANA, 4, $primera['siguiente_cursor']);

    $nombres = fn (array $pagina): array => array_map(fn ($t): string => $t->nombre, $pagina['terrenos']);

    expect($nombres($primera))->toBe(['Lote A', 'Lote B', 'Lote B', 'Lote C'])
        ->and($primera['siguiente_cursor'])->toBeString()
        ->and($nombres($segunda))->toBe(['Lote D', 'Lote E'])
        ->and($segunda['siguiente_cursor'])->toBeNull()
        ->and(array_unique(array_map(fn ($t): int => $t->id, [...$primera['terrenos'], ...$segunda['terrenos']])))->toHaveCount(6)
        ->and($terrenos->listar(PAG_ANA))->toHaveCount(6)
        ->and(collect($terrenos->listarPaginado(PAG_BETO, 50, null)['terrenos'])->pluck('nombre')->all())->toBe(['Ajeno']);
});

test('los contactos pagan con el principal primero y un contacto dado de baja no rompe el cursor', function () {
    pagMundo();
    $ana = pagCliente(PAG_ANA);
    $otro = pagCliente(PAG_BETO);
    $ids = [];
    foreach ([[1, 'Uno', false], [2, 'Dos', true], [3, 'Tres', false], [4, 'Cuatro', false]] as [$n, $nombre, $principal]) {
        $ids[$n] = DB::table('sol_cliente_contactos')->insertGetId(['cliente_id' => $ana, 'nombre' => $nombre, 'telefono' => "7000000{$n}", 'es_principal' => $principal, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('sol_cliente_contactos')->insert(['cliente_id' => $otro, 'nombre' => 'Ajeno', 'telefono' => '70000099', 'es_principal' => true, 'created_at' => now(), 'updated_at' => now()]);
    $cliente = app(ClienteDeLaCuenta::class)->resolver(PAG_ANA);
    $contactos = app(GestionarContactos::class);

    $primera = $contactos->listarPaginado($cliente, 2, null);
    DB::table('sol_cliente_contactos')->where('id', $ids[3])->update(['deleted_at' => now()]);
    $segunda = $contactos->listarPaginado($cliente, 2, $primera['siguiente_cursor']);

    $nombres = fn (array $pagina): array => array_map(fn ($c): string => $c->nombre, $pagina['contactos']);

    expect($nombres($primera))->toBe(['Dos', 'Uno'])
        ->and($nombres($segunda))->toBe(['Cuatro'])
        ->and($segunda['siguiente_cursor'])->toBeNull()
        ->and($contactos->listar($cliente))->toHaveCount(3);
});

test('los avisos pagan de más nuevo a más viejo con el id de desempate y sin parámetros responden como antes', function () {
    pagMundo();
    $mismoInstante = now();
    foreach ([PAG_ANA => 5, PAG_BETO => 2] as $usuario => $cuantos) {
        for ($i = 1; $i <= $cuantos; $i++) {
            DB::table('ntf_notificaciones')->insert([
                'usuario_id' => $usuario, 'tipo' => 'oferta_recibida', 'clave_evento' => "{$usuario}-{$i}", 'recurso_tipo' => 'solicitud', 'recurso_id' => $i,
                // Los dos últimos comparten segundo: el id desempata.
                'created_at' => $i >= 4 ? $mismoInstante : $mismoInstante->copy()->subMinutes(10 - $i), 'updated_at' => $mismoInstante,
                'leida_en' => $i === 5 ? null : $mismoInstante,
            ]);
        }
    }
    Auth::guard('sanctum')->setUser(new GenericUser(['id' => PAG_ANA]));
    $controlador = app(NotificacionesController::class);
    $pedir = fn (array $consulta): array => $controlador->index(Request::create('/api/notificaciones', 'GET', $consulta), new class implements LecturaContextoSolicitudes
    {
        public function porIds(array $ids): array
        {
            return [];
        }

        public function conteoPorEstado(): array
        {
            return [];
        }
    })->getData(true);

    $primera = $pedir(['limite' => 2]);
    $segunda = $pedir(['limite' => 2, 'cursor' => $primera['siguiente_cursor']]);
    $tercera = $pedir(['limite' => 2, 'cursor' => $segunda['siguiente_cursor']]);
    $recursos = fn (array $pagina): array => array_column($pagina['data'], 'recurso_id');
    $vieja = $pedir([]);

    expect($recursos($primera))->toBe([5, 4])
        ->and($recursos($segunda))->toBe([3, 2])
        ->and($recursos($tercera))->toBe([1])
        ->and($tercera['siguiente_cursor'])->toBeNull()
        ->and($primera['no_leidas'])->toBe(1)
        ->and(array_keys($vieja))->toBe(['data', 'no_leidas'])
        ->and($vieja['data'])->toHaveCount(5)
        ->and($vieja['data'][0]['leida'])->toBeFalse()
        ->and(fn () => $pedir(['limite' => 51]))->toThrow(ValidationException::class)
        ->and(fn () => $pedir(['limite' => 0]))->toThrow(ValidationException::class);

    // Alcance: Beto solo ve lo suyo.
    Auth::guard('sanctum')->setUser(new GenericUser(['id' => PAG_BETO]));
    expect($recursos($pedir(['limite' => 50])))->toBe([2, 1]);
});

test('el resumen del historial se calcula sobre todas las solicitudes, no sobre la página, y los conteos siguen la definición de la app', function () {
    pagMundo();
    $ana = pagCliente(PAG_ANA);
    $beto = pagCliente(PAG_BETO);
    $terreno = pagTerreno($ana, 'Lote A');
    $ajeno = pagTerreno($beto, 'Ajeno');

    foreach ([['borrador', null], ['abierta', null], ['con_ofertas', null], ['adjudicada', null], ['en_ejecucion', null], ['en_reclamo', null], ['cancelada', null]] as [$estado]) {
        pagSolicitud($ana, $terreno, $estado);
    }
    pagSolicitud($ana, $terreno, 'finalizada', ['hectareas_ejecutadas' => '78.5000', 'ventana_desde' => '2026-12-05']);
    pagSolicitud($ana, $terreno, 'calificada', ['hectareas_ejecutadas' => '20.2500', 'ventana_desde' => '2026-12-01']);
    pagSolicitud($ana, $terreno, 'calificada', ['hectareas_ejecutadas' => '10.0000', 'ventana_desde' => '2026-10-15']);
    pagSolicitud($ana, $terreno, 'finalizada', ['hectareas_ejecutadas' => '5.0000', 'ventana_desde' => null, 'created_at' => '2026-03-02 08:00:00']);
    pagSolicitud($ana, $terreno, 'finalizada', ['hectareas_ejecutadas' => '999.0000', 'ventana_desde' => '2025-01-10']);
    pagSolicitud($beto, $ajeno, 'finalizada', ['hectareas_ejecutadas' => '500.0000', 'ventana_desde' => '2026-12-05']);

    $resumen = app(ResumirSolicitudesDelCliente::class)->ejecutar(PAG_ANA);
    $pagina = app(ListarSolicitudesDelCliente::class)->ejecutar(PAG_ANA, null, null, 3);

    expect($pagina->count())->toBe(3)->and($pagina->total())->toBe(12)
        ->and($resumen['conteos'])->toBe(['todas' => 12, 'activas' => 9, 'terminadas' => 5])
        ->and($resumen['hectareas_fumigadas'])->toBe('1112.7500')
        ->and($resumen['hectareas_por_mes'])->toHaveCount(12)
        ->and($resumen['hectareas_por_mes'][0])->toBe(['mes' => '2026-01', 'hectareas' => '0.0000'])
        ->and($resumen['hectareas_por_mes'][2])->toBe(['mes' => '2026-03', 'hectareas' => '5.0000'])
        ->and($resumen['hectareas_por_mes'][9])->toBe(['mes' => '2026-10', 'hectareas' => '10.0000'])
        ->and($resumen['hectareas_por_mes'][11])->toBe(['mes' => '2026-12', 'hectareas' => '98.7500'])
        ->and(app(ResumirSolicitudesDelCliente::class)->ejecutar(PAG_BETO)['hectareas_fumigadas'])->toBe('500.0000');
});

test('cada fila del listado trae la oferta adjudicada, el puntaje del cliente y las ofertas vigentes', function () {
    pagMundo();
    $ana = pagCliente(PAG_ANA);
    $terreno = pagTerreno($ana, 'Lote A');
    $conOfertas = pagSolicitud($ana, $terreno, 'con_ofertas');
    $adjudicada = pagSolicitud($ana, $terreno, 'adjudicada', ['oferta_adjudicada_id' => 5, 'proveedor_id' => 7, 'precio_ha_acordado' => '118.0000']);
    $calificada = pagSolicitud($ana, $terreno, 'calificada', ['oferta_adjudicada_id' => 6, 'proveedor_id' => 7]);

    $oferta = fn (int $solicitud, int $proveedor, int $numero, string $estado): array => [
        'uuid_cliente' => (string) Str::uuid(), 'solicitud_id' => $solicitud, 'proveedor_id' => $proveedor, 'numero' => $numero, 'autor' => 'proveedor',
        'tipo' => 'contraoferta', 'precio_ha' => '120.0000', 'monto_estimado' => '9600.00', 'estado' => $estado, 'es_definitiva' => false,
        'vence_en' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
    ];
    DB::table('neg_ofertas')->insert([
        $oferta($conOfertas, 7, 1, 'vigente'), $oferta($conOfertas, 8, 1, 'vigente'), $oferta($conOfertas, 9, 1, 'rechazada'),
        $oferta($adjudicada, 7, 1, 'aceptada'),
    ]);
    DB::table('cal_calificaciones')->insert([
        'uuid_cliente' => (string) Str::uuid(), 'solicitud_id' => $calificada, 'proveedor_id' => 7, 'cliente_id' => $ana, 'autor_usuario_id' => PAG_ANA,
        'autor_rol' => 'cliente', 'sujeto_tipo' => 'proveedor', 'sujeto_id' => 7, 'estrellas' => 4, 'etiquetas' => '[]', 'estado' => 'visible',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([
        7 => new DatosProveedor(7, 701, 'independiente', 'Fumigaciones Siete', 'aprobado', telefono: '+591 70011122'),
    ], []));

    $pagina = app(ListarSolicitudesDelCliente::class)->ejecutar(PAG_ANA);
    app(CompletarListadoDeSolicitudes::class)->ejecutar($pagina->getCollection());
    $filas = collect(SolicitudServicioResource::collection($pagina->getCollection())->resolve(Request::create('/')))->keyBy('id');

    expect($filas[$conOfertas]['oferta_adjudicada'])->toBeNull()
        ->and($filas[$conOfertas]['ofertas_vigentes'])->toBe(2)
        ->and($filas[$conOfertas]['puntaje_cliente'])->toBeNull()
        ->and($filas[$adjudicada]['oferta_adjudicada'])->toBe(['id' => 5, 'proveedor_id' => 7, 'proveedor_nombre' => 'Fumigaciones Siete', 'proveedor_telefono' => '+591 70011122'])
        ->and($filas[$adjudicada]['ofertas_vigentes'])->toBe(0)
        ->and($filas[$calificada]['puntaje_cliente'])->toBe(4);

    // La lista de siempre no cambia de forma: sin completar, esas claves no viajan.
    $sinCompletar = (new SolicitudServicioResource(SolicitudServicio::query()->find($conOfertas)))->resolve(Request::create('/'));
    expect($sinCompletar)->not->toHaveKeys(['oferta_adjudicada', 'puntaje_cliente', 'ofertas_vigentes']);
});
