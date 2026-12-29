<?php

use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Solicitudes\Aplicacion\CrearSolicitud;
use App\Dominios\Solicitudes\Aplicacion\EditarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\LecturaMercado;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CrearSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\SolicitudServicioResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;
use Tests\TestCase;

/*
 * Lo que el cliente pide al publicar, como campos propios de la solicitud (`POST /api/solicitudes`):
 * tipo de insumo y productos del catálogo (HU-79), número de aplicaciones, la urgencia que declara
 * el cliente con su fecha límite y motivo (`negociacion-contrato.md` §3.10) y la limpieza del
 * terreno congelada en la solicitud. También lo que ve el operador antes de ofertar
 * y el catálogo público. Contra el ESQUEMA REAL (las migraciones, en SQLite en memoria).
 */

uses(TestCase::class);

const INSUMO_USUARIO_ANA = 411;

/** @return int el id del terreno de la clienta Ana */
function insumoEsquemaConTerreno(array $terreno = []): int
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_terreno_fotos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_solicitud_cambios_estado_table',
        'create_flo_drones_table',
        'create_prv_proveedores_table',
        'crea_sec_contactos_referencia',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_cancelaciones_table',
        'create_neg_mensajes_table',
        'create_neg_preferencias_table',
        'create_flo_dron_fotos_table',
        ...Esquema::PENALIZACIONES,
    ]);
    Ubicaciones::sembrar();

    foreach (['neg_ofertas', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terreno_fotos', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $clienteId = DB::table('sol_clientes')->insertGetId([
        'usuario_id' => INSUMO_USUARIO_ANA, 'nombre' => 'Ana', 'telefono' => '70012345',
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId,
        'nombre' => 'La Esperanza',
        'hectareas' => '100.0000',
        'cultivo' => 'Soya',
        'acceso_dificil' => false,
        'geometria' => json_encode(['type' => 'Point', 'coordinates' => [-63.18, -17.78]]),
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO,
        'provincia_codigo' => Ubicaciones::PROVINCIA,
        'created_at' => now(),
        'updated_at' => now(),
        ...$terreno,
    ]);
}

/** @return array<string, mixed> */
function pedidoConInsumo(int $terrenoId, array $cambios = []): array
{
    return [
        'uuid_cliente' => (string) Str::uuid(),
        'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato 480 SL, 2 L/ha',
        'precio_ha_propuesto' => '125',
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $datos
 * @return array<string, list<string>>
 */
function erroresDelPedido(array $datos): array
{
    $peticion = CrearSolicitudRequest::create('/api/solicitudes', 'POST', $datos);

    return Validator::make($datos, $peticion->rules())->errors()->toArray();
}

beforeEach(function () {
    // Sin base de cuentas: el bloqueo de fila se prueba en AccionesSobreCuentaTest.
    app()->instance(CuentasVigentes::class, new class implements CuentasVigentes
    {
        public function bloquear(array $usuarioIds): void {}
    });
    Carbon::setTestNow('2026-12-02 10:00:00');
    Event::fake([SolicitudAbierta::class]);
});

afterEach(fn () => Carbon::setTestNow());

test('la petición acepta insumo, productos de su catálogo, aplicaciones, urgencia y limpieza, y no exige la distancia que mandan las apps viejas', function () {
    $terreno = insumoEsquemaConTerreno();

    expect(erroresDelPedido(pedidoConInsumo($terreno, [
        'tipo_insumo' => 'liquido',
        'productos' => ['herbicida', 'coadyuvante'],
        'numero_aplicaciones' => 2,
        'urgente' => true,
        'fecha_limite' => '2026-12-08',
        'motivo_urgencia' => 'plaga',
        'limpieza' => 'limpio',
        'distancia_hacienda_km' => '12.5',
    ])))->toBe([])
        ->and(erroresDelPedido(pedidoConInsumo($terreno, ['producto_indicado' => null, 'tipo_insumo' => 'solido', 'productos' => ['semilla_pasto']])))->toBe([]);
});

test('regresión: la petición de siempre, sin los campos nuevos, sigue siendo válida', function () {
    $terreno = insumoEsquemaConTerreno();

    expect(erroresDelPedido(pedidoConInsumo($terreno)))->toBe([]);
});

test('la petición rechaza lo que está fuera de catálogo o de rango', function () {
    $terreno = insumoEsquemaConTerreno();
    $pedido = fn (array $cambios): array => erroresDelPedido(pedidoConInsumo($terreno, $cambios));

    expect($pedido(['tipo_insumo' => 'solido', 'productos' => ['herbicida']]))->toHaveKey('productos.0')
        ->and($pedido(['tipo_insumo' => 'liquido', 'productos' => ['glifosato']]))->toHaveKey('productos.0')
        ->and($pedido(['tipo_insumo' => 'liquido', 'productos' => ['herbicida', 'herbicida']]))->toHaveKey('productos.0')
        ->and($pedido(['productos' => ['herbicida']]))->toHaveKey('tipo_insumo')
        ->and($pedido(['tipo_insumo' => 'gaseoso']))->toHaveKey('tipo_insumo')
        ->and($pedido(['numero_aplicaciones' => 0]))->toHaveKey('numero_aplicaciones')
        ->and($pedido(['numero_aplicaciones' => 4]))->toHaveKey('numero_aplicaciones')
        ->and($pedido(['motivo_urgencia' => 'capricho']))->toHaveKey('motivo_urgencia')
        ->and($pedido(['fecha_limite' => '08/12/2026']))->toHaveKey('fecha_limite')
        ->and($pedido(['limpieza' => 'pocos_obstaculos']))->toHaveKey('limpieza')
        ->and($pedido(['distancia_hacienda_km' => '-3']))->toBe([])
        ->and($pedido(['producto_indicado' => null]))->toHaveKey('producto_indicado');
});

test('crear guarda los campos nuevos y el recurso los devuelve tal como viajan en el contrato', function () {
    $terreno = insumoEsquemaConTerreno();

    [$solicitud] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
        'tipo_insumo' => 'liquido',
        'productos' => ['herbicida', 'coadyuvante'],
        'numero_aplicaciones' => 2,
        'urgente' => true,
        'fecha_limite' => '2026-12-08',
        'motivo_urgencia' => 'plaga',
        'limpieza' => 'algunos_obstaculos',
        'distancia_hacienda_km' => '12.5',
    ]));

    $json = (new SolicitudServicioResource($solicitud->refresh()))->resolve();

    expect($json)->toMatchArray([
        'tipo_insumo' => 'liquido',
        'productos' => ['herbicida', 'coadyuvante'],
        'numero_aplicaciones' => 2,
        'urgente' => true,
        'fecha_limite' => '2026-12-08',
        'motivo_urgencia' => 'plaga',
        'limpieza' => 'algunos_obstaculos',
        'producto_indicado' => 'Glifosato 480 SL, 2 L/ha',
    ])->and($json)->not->toHaveKey('distancia_hacienda_km');
});

test('regresión: sin los campos nuevos la solicitud se crea como antes y los devuelve vacíos', function () {
    $terreno = insumoEsquemaConTerreno();

    [$solicitud, $creada] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno));
    $json = (new SolicitudServicioResource($solicitud->refresh()))->resolve();

    expect($creada)->toBeTrue()
        ->and($json)->toMatchArray([
            'tipo_insumo' => null,
            'productos' => [],
            'numero_aplicaciones' => null,
            'urgente' => false,
            'fecha_limite' => null,
            'motivo_urgencia' => null,
            'limpieza' => null,
        ]);
});

test('solo con productos marcados, el producto indicado se arma con sus nombres', function () {
    $terreno = insumoEsquemaConTerreno();

    [$solicitud] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
        'producto_indicado' => null,
        'tipo_insumo' => 'solido',
        'productos' => ['fertilizante', 'semilla_pasto'],
    ]));

    expect($solicitud->producto_indicado)->toBe('Fertilizante, Semilla de pasto');
});

test('la limpieza que no envía el cliente se copia del terreno', function () {
    $terreno = insumoEsquemaConTerreno(['limpieza' => 'muchos_obstaculos']);

    [$copiada] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno));
    [$propia] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, ['limpieza' => 'limpio']));

    expect($copiada->limpieza?->value)->toBe('muchos_obstaculos')
        ->and($propia->limpieza?->value)->toBe('limpio');
});

test('la urgencia la declara el cliente: sin urgente, la fecha límite y el motivo se ignoran', function () {
    $terreno = insumoEsquemaConTerreno();

    [$solicitud] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
        'urgente' => false,
        'fecha_limite' => '2026-12-03',
        'motivo_urgencia' => 'clima',
        'ventana_desde' => '2026-12-03',
        'ventana_hasta' => '2026-12-03',
    ]));

    expect($solicitud->urgente)->toBeFalse()
        ->and($solicitud->fecha_limite)->toBeNull()
        ->and($solicitud->motivo_urgencia)->toBeNull();
});

test('la fecha deseada (ventana_desde) nunca es hacia atrás: ayer se rechaza', function () {
    $terreno = insumoEsquemaConTerreno();

    try {
        app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
            'ventana_desde' => '2026-12-01',
            'ventana_hasta' => '2026-12-10',
        ]));
        $this->fail('Debió rechazar la fecha deseada vencida.');
    } catch (SolicitudInvalida $excepcion) {
        expect($excepcion->campo)->toBe('ventana_desde');
    }

    expect(DB::table('sol_solicitudes_servicio')->count())->toBe(0);
});

test('la fecha deseada de hoy y de mañana se acepta', function () {
    $terreno = insumoEsquemaConTerreno();

    [$hoy] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
        'ventana_desde' => '2026-12-02',
        'ventana_hasta' => '2026-12-05',
    ]));
    [$manana] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
        'ventana_desde' => '2026-12-03',
        'ventana_hasta' => '2026-12-05',
    ]));

    expect($hoy->ventana_desde?->toDateString())->toBe('2026-12-02')
        ->and($manana->ventana_desde?->toDateString())->toBe('2026-12-03');
});

test('al editar, una ventana_desde vieja que el cliente no toca no se revalida contra hoy', function () {
    $terreno = insumoEsquemaConTerreno();
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
        'ventana_desde' => '2026-12-02',
        'ventana_hasta' => '2026-12-10',
    ]));

    Carbon::setTestNow('2026-12-05 10:00:00');

    // Solo cambia el precio: la ventana_desde (ya en el pasado para el "hoy" de ahora) no se toca ni se revalida.
    $editada = app(EditarSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, $solicitud->id, [
        'precio_ha_propuesto' => '130',
    ]);

    expect($editada->ventana_desde?->toDateString())->toBe('2026-12-02')
        ->and((string) $editada->precio_ha_propuesto)->toBe('130.0000');
});

test('al editar, cambiar la ventana_desde a una fecha pasada se rechaza', function () {
    $terreno = insumoEsquemaConTerreno();
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
        'ventana_desde' => '2026-12-02',
        'ventana_hasta' => '2026-12-10',
    ]));

    try {
        app(EditarSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, $solicitud->id, [
            'ventana_desde' => '2026-12-01',
            'ventana_hasta' => '2026-12-10',
        ]);
        $this->fail('Debió rechazar la fecha deseada vencida.');
    } catch (SolicitudInvalida $excepcion) {
        expect($excepcion->campo)->toBe('ventana_desde');
    }
});

test('una urgente exige fecha límite de hoy hasta el tope y no anterior a la fecha deseada', function (array $cambios, string $campo) {
    $terreno = insumoEsquemaConTerreno();

    try {
        app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, ['urgente' => true, ...$cambios]));
        $this->fail('Debió rechazar la urgencia.');
    } catch (SolicitudInvalida $excepcion) {
        expect($excepcion->campo)->toBe($campo);
    }

    expect(DB::table('sol_solicitudes_servicio')->count())->toBe(0);
})->with([
    'sin fecha límite' => [[], 'fecha_limite'],
    'fecha límite pasada' => [['fecha_limite' => '2026-12-01'], 'fecha_limite'],
    'más allá de 14 días' => [['fecha_limite' => '2026-12-17'], 'fecha_limite'],
    'fecha deseada posterior' => [['fecha_limite' => '2026-12-05', 'ventana_desde' => '2026-12-04', 'ventana_hasta' => '2026-12-06'], 'ventana_hasta'],
]);

test('una urgente con fecha límite hoy o en el tope exacto es válida', function () {
    $terreno = insumoEsquemaConTerreno();

    [$hoy] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, ['urgente' => true, 'fecha_limite' => '2026-12-02']));
    [$tope] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, ['urgente' => true, 'fecha_limite' => '2026-12-16', 'ventana_desde' => '2026-12-10', 'ventana_hasta' => '2026-12-16']));

    expect($hoy->fecha_limite?->toDateString())->toBe('2026-12-02')
        ->and($tope->fecha_limite?->toDateString())->toBe('2026-12-16')
        ->and($tope->motivo_urgencia)->toBeNull();
});

test('al publicar, la limpieza que faltaba se congela desde el terreno y el operador las ve antes de ofertar', function () {
    $terreno = insumoEsquemaConTerreno();
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, [
        'tipo_insumo' => 'liquido',
        'productos' => ['fungicida'],
        'numero_aplicaciones' => 3,
        'urgente' => true,
        'fecha_limite' => '2026-12-06',
        'motivo_urgencia' => 'clima',
    ]));
    DB::table('sol_terrenos')->where('id', $terreno)->update(['limpieza' => 'algunos_obstaculos']);

    app(PublicarSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, $solicitud->id);
    // Corregir el terreno después no cambia lo que ve el operador.
    DB::table('sol_terrenos')->where('id', $terreno)->update(['limpieza' => 'limpio']);

    $abierta = app(LecturaMercado::class)->abierta($solicitud->id);

    expect($abierta)->not->toBeNull()
        ->and($abierta->limpieza)->toBe('algunos_obstaculos')
        ->and($abierta->tipoInsumo)->toBe('liquido')
        ->and($abierta->productos)->toBe(['fungicida'])
        ->and($abierta->numeroAplicaciones)->toBe(3)
        ->and($abierta->urgente)->toBeTrue()
        ->and($abierta->fechaLimite)->toBe('2026-12-06')
        ->and($abierta->motivoUrgencia)->toBe('clima')
        ->and($abierta->centro)->toBe(['latitud' => -17.78, 'longitud' => -63.18]);
});

test('una urgente que esperó en borrador hasta pasar su fecha límite no se publica', function () {
    $terreno = insumoEsquemaConTerreno();
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, pedidoConInsumo($terreno, ['urgente' => true, 'fecha_limite' => '2026-12-03']));

    Carbon::setTestNow('2026-12-04 10:00:00');

    expect(fn () => app(PublicarSolicitud::class)->ejecutar(INSUMO_USUARIO_ANA, $solicitud->id))->toThrow(SolicitudInvalida::class);
});

test('los catálogos de productos y de urgencia se leen sin token', function () {
    $productos = $this->getJson('/api/catalogos/productos')->assertOk()->json();
    $urgencia = $this->getJson('/api/catalogos/urgencia')->assertOk()->json();

    expect(array_column($productos['tipos_insumo'], 'codigo'))->toBe(['liquido', 'solido'])
        ->and(array_column($productos['tipos_insumo'][0]['productos'], 'codigo'))->toBe(['insecticida', 'herbicida', 'fungicida', 'fertilizante', 'coadyuvante', 'antiespumante'])
        ->and($productos['tipos_insumo'][1]['productos'])->toBe([['codigo' => 'fertilizante', 'nombre' => 'Fertilizante'], ['codigo' => 'semilla_pasto', 'nombre' => 'Semilla de pasto']])
        ->and($productos['aplicaciones_maximas'])->toBe(3)
        ->and(array_column($productos['limpieza'], 'codigo'))->toBe(['limpio', 'algunos_obstaculos', 'muchos_obstaculos'])
        ->and($urgencia['dias_maximos'])->toBe(14)
        ->and($urgencia['dias_sugerencia'])->toBe(2)
        ->and(array_column($urgencia['motivos'], 'codigo'))->toBe(['plaga', 'siembra', 'cosecha', 'clima', 'otro']);
});
