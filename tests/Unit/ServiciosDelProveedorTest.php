<?php

use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Aplicacion\ListarServiciosDelProveedor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * `GET /api/proveedores/mi/servicios` (ADR 0052): los servicios que lleva la cuenta del proveedor,
 * contra el ESQUEMA REAL (las migraciones, en SQLite en memoria) y la lectura real de `Solicitudes`.
 *
 * Lo que se garantiza:
 *
 *   1. Alcance: el titular ve lo adjudicado a su proveedor y el operador lo de sus equipos; nunca lo de otros.
 *   2. Estados: `adjudicada`, `en_ejecucion`, `finalizada`, `calificada`, `en_reclamo` y `cancelada` por rescisión; ninguno más.
 *   3. Orden: los activos primero y, dentro de cada grupo, el más reciente primero.
 *   4. Forma: la del antiguo servicio asignado del pull de catálogo, más la rescisión y el monto final.
 *   5. `puede_calificar_cliente`: verdadero hasta que el proveedor califica al cliente o vence el plazo de 7 días.
 */

uses(TestCase::class);

/** Las claves que traía cada servicio asignado del pull de catálogo que reemplaza este endpoint. */
/** Lo que el servicio del proveedor suma desde el ADR 0058: rango de inicio, «Trabajo iniciado», causa y tramo de la rescisión y propuestas pendientes. */
const CLAVES_DEL_TRABAJO_ESCALONADO = [
    'inicio_desde', 'inicio_hasta', 'iniciada_en', 'iniciada_por', 'rescision_causa', 'rescision_tramo', 'reprogramacion_pendiente', 'rescision_mutua_pendiente',
];

const CLAVES_DEL_SERVICIO_ASIGNADO = [
    'id', 'uuid_cliente', 'estado', 'equipo_id', 'tipo_aplicacion', 'hectareas_solicitadas', 'cultivo', 'producto_indicado',
    'aporta_producto', 'ventana_desde', 'ventana_hasta', 'urgente', 'limpieza', 'disposicion_lotes', 'observaciones', 'terreno', 'precio_ha_propuesto',
    'precio_ha_acordado', 'hectareas_ejecutadas', 'porcentaje_avance', 'contacto', 'updated_at', 'detalle_hectareas', 'contactos_de_referencia',
];

function serviciosEsquema(): void
{
    Schema::disableForeignKeyConstraints();

    $migraciones = [
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'agrega_disposicion_lotes_a_sol_solicitudes_servicio',
        ...Esquema::PROPUESTAS,
        'create_flo_drones_table',
        'create_prv_proveedores_table',
        'crea_sec_contactos_referencia',
        'create_cal_calificaciones_table',
        'renombra_razon_social_a_nombre',
        'elimina_los_datos_de_empresa_de_los_usuarios',
    ];

    static $instancias = [];

    foreach ($migraciones as $nombre) {
        $archivos = glob(database_path("migrations/*_{$nombre}.php")) ?: [];

        if (count($archivos) !== 1) {
            throw new RuntimeException("Se esperaba exactamente una migración {$nombre}.");
        }

        $instancias[$archivos[0]] ??= require $archivos[0];

        try {
            $instancias[$archivos[0]]->up();
        } catch (QueryException $excepcion) {
            if (! str_contains($excepcion->getMessage(), 'already exists')) {
                throw $excepcion;
            }
        }
    }
}

function servicioTerreno(): int
{
    return DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => 1,
        'nombre' => 'Lote Norte',
        'geometria' => json_encode(['type' => 'Polygon', 'coordinates' => [[[0, 0], [0, 1], [1, 1], [0, 0]]]]),
        'hectareas' => '120.5000',
        'cultivo' => 'Soya',
        'acceso_dificil' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** @param array<string, mixed> $extra */
function servicioSolicitud(string $estado, ?int $equipoId, ?int $proveedorId = null, ?Carbon $modificada = null, array $extra = []): int
{
    DB::table('sol_clientes')->insertOrIgnore(['id' => 1, 'usuario_id' => 55, 'nombre' => 'Cliente Ana', 'telefono' => '70011122', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);

    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(),
        'cliente_id' => 1,
        'terreno_id' => servicioTerreno(),
        'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80.0000',
        'producto_indicado' => 'Glifosato',
        'aporta_producto' => 'cliente',
        'ventana_desde' => '2026-12-01',
        'ventana_hasta' => '2026-12-10',
        'urgente' => false,
        'estado' => $estado,
        'equipo_id' => $equipoId,
        'proveedor_id' => $proveedorId,
        'created_at' => $modificada ?? now(),
        'updated_at' => $modificada ?? now(),
        ...$extra,
    ]);
}

/**
 * El caso de uso con la cuenta acotada: titular del proveedor `$proveedorId` (o ninguno) y operador de `$equipos`.
 *
 * @param  list<int>  $equipos
 * @return list<array<string, mixed>>
 */
function misServicios(?int $proveedorId = 3, array $equipos = [7]): array
{
    test()->mock(LecturaProveedores::class)
        ->shouldReceive('proveedorDelTitular')
        ->andReturn($proveedorId === null ? null : new DatosProveedor($proveedorId, 9, 'tercero', 'Fumigaciones Sur', 'aprobado'));
    test()->mock(LecturaEquipos::class)->shouldReceive('equiposDeCuenta')->andReturn($equipos);

    return array_map(fn ($servicio): array => $servicio->toArray(), app(ListarServiciosDelProveedor::class)->ejecutar(9));
}

beforeEach(function () {
    serviciosEsquema();
    DB::table('sol_solicitudes_servicio')->delete();
    DB::table('cal_calificaciones')->delete();
    DB::table('sol_terrenos')->delete();
    Carbon::setTestNow('2026-12-02 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

test('el operador ve los servicios de su equipo y el titular los de su proveedor, y nunca los de otros', function () {
    $delEquipo = servicioSolicitud('adjudicada', 7, 4);
    $delProveedor = servicioSolicitud('en_ejecucion', 8, 3);
    servicioSolicitud('adjudicada', 99, 4);
    servicioSolicitud('adjudicada', 98, 5);

    expect(array_column(misServicios(3, [7]), 'id'))->toEqualCanonicalizing([$delEquipo, $delProveedor])
        ->and(array_column(misServicios(null, [7]), 'id'))->toBe([$delEquipo])
        ->and(array_column(misServicios(3, []), 'id'))->toBe([$delProveedor]);
});

test('una cuenta sin proveedor ni equipo recibe la lista vacía', function () {
    servicioSolicitud('adjudicada', 7, 3);

    expect(misServicios(null, []))->toBe([]);
});

test('incluye adjudicada, en ejecución, finalizada, calificada, en reclamo y cancelada por rescisión, y ningún otro estado', function () {
    $incluidos = [
        servicioSolicitud('adjudicada', 7),
        servicioSolicitud('en_ejecucion', 7),
        servicioSolicitud('finalizada', 7, extra: ['monto_final' => '9440.00', 'hectareas_ejecutadas' => '80.0000', 'porcentaje_avance' => '100.00']),
        servicioSolicitud('calificada', 7, extra: ['monto_final' => '9440.00', 'finalizada_en' => now()]),
        servicioSolicitud('en_reclamo', 7, extra: ['monto_final' => '9440.00', 'finalizada_en' => now()]),
        servicioSolicitud('cancelada', 7, extra: ['rescindida_por' => 'cliente', 'motivo_rescision' => 'No se presentó el equipo', 'rescindida_en' => now()]),
    ];

    servicioSolicitud('cancelada', 7);
    servicioSolicitud('abierta', 7);
    servicioSolicitud('con_ofertas', 7);
    servicioSolicitud('borrador', 7);

    expect(array_column(misServicios(), 'id'))->toEqualCanonicalizing($incluidos);
});

test('los activos van primero y dentro de cada grupo el más reciente primero', function () {
    $finalizadaReciente = servicioSolicitud('finalizada', 7, modificada: Carbon::parse('2026-12-02 09:00:00'));
    $adjudicadaVieja = servicioSolicitud('adjudicada', 7, modificada: Carbon::parse('2026-11-20 09:00:00'));
    $enEjecucionNueva = servicioSolicitud('en_ejecucion', 7, modificada: Carbon::parse('2026-12-01 09:00:00'));
    $rescindida = servicioSolicitud('cancelada', 7, modificada: Carbon::parse('2026-12-02 08:00:00'), extra: ['rescindida_por' => 'proveedor', 'motivo_rescision' => 'El dron quedó en mantenimiento', 'rescindida_en' => now()]);

    expect(array_column(misServicios(), 'id'))->toBe([$enEjecucionNueva, $adjudicadaVieja, $finalizadaReciente, $rescindida]);
});

test('cada servicio trae la forma del servicio asignado del catálogo más la rescisión y el monto final', function () {
    servicioSolicitud('cancelada', 7, extra: ['rescindida_por' => 'cliente', 'motivo_rescision' => 'No se presentó el equipo', 'rescindida_en' => '2026-12-01 15:30:00', 'precio_ha_acordado' => '118.0000']);

    $servicio = misServicios()[0];

    expect($servicio)->toHaveKeys([...CLAVES_DEL_SERVICIO_ASIGNADO, 'rescindida_por', 'motivo_rescision', 'rescindida_en', 'monto_final', 'puede_calificar_cliente', 'calificacion', ...CLAVES_DEL_TRABAJO_ESCALONADO])
        ->and(array_keys($servicio))->toHaveCount(count(CLAVES_DEL_SERVICIO_ASIGNADO) + 6 + count(CLAVES_DEL_TRABAJO_ESCALONADO))
        ->and($servicio['estado'])->toBe('cancelada')
        ->and($servicio['equipo_id'])->toBe(7)
        ->and($servicio['hectareas_solicitadas'])->toBe('80.0000')
        ->and($servicio['precio_ha_acordado'])->toBe('118.0000')
        ->and($servicio['terreno']['nombre'])->toBe('Lote Norte')
        ->and($servicio['terreno']['hectareas'])->toBe('120.5000')
        ->and($servicio['terreno']['geometria']['type'])->toBe('Polygon')
        ->and($servicio['contacto'])->toBe(['nombre' => 'Cliente Ana', 'telefono' => '70011122'])
        ->and($servicio['contactos_de_referencia'])->toBe([])
        ->and($servicio['rescindida_por'])->toBe('cliente')
        // El proveedor es la contraparte de quien rescindió (el cliente): no ve el motivo (decisión del 21/12/2026).
        ->and($servicio['motivo_rescision'])->toBeNull()
        ->and($servicio['rescindida_en'])->toStartWith('2026-12-01T15:30:00')
        ->and($servicio['monto_final'])->toBeNull();
});

test('el proveedor ve su propio motivo de rescisión, pero no el del cliente (decisión del 21/12/2026)', function () {
    $porCliente = servicioSolicitud('cancelada', 7, extra: ['rescindida_por' => 'cliente', 'motivo_rescision' => 'No se presentó el equipo', 'rescindida_en' => now()]);
    $porProveedor = servicioSolicitud('cancelada', 7, extra: ['rescindida_por' => 'proveedor', 'motivo_rescision' => 'El dron quedó en mantenimiento', 'rescindida_en' => now()]);
    $porMutuo = servicioSolicitud('cancelada', 7, extra: ['rescindida_por' => 'mutuo', 'motivo_rescision' => 'Acuerdo de las dos partes', 'rescindida_en' => now()]);

    $porId = array_column(misServicios(), null, 'id');

    expect($porId[$porCliente]['motivo_rescision'])->toBeNull()
        ->and($porId[$porProveedor]['motivo_rescision'])->toBe('El dron quedó en mantenimiento')
        ->and($porId[$porMutuo]['motivo_rescision'])->toBe('Acuerdo de las dos partes');
});

test('un servicio finalizado trae su monto final y uno vivo no trae rescisión', function () {
    servicioSolicitud('finalizada', 7, extra: ['monto_final' => '9440.00']);
    servicioSolicitud('adjudicada', 7);

    $porEstado = array_column(misServicios(), null, 'estado');

    expect($porEstado['finalizada']['monto_final'])->toBe('9440.00')
        ->and($porEstado['finalizada']['rescindida_por'])->toBeNull()
        ->and($porEstado['adjudicada']['monto_final'])->toBeNull()
        ->and($porEstado['adjudicada']['rescindida_en'])->toBeNull();
});

test('cada servicio trae los obstáculos, la disposición de los lotes y las observaciones, o nulo si no se declararon', function () {
    $con = servicioSolicitud('adjudicada', 7, extra: ['limpieza' => 'algunos_obstaculos', 'disposicion_lotes' => 'separados', 'observaciones' => 'Entrar por el portón sur.']);
    $sin = servicioSolicitud('adjudicada', 7, extra: ['limpieza' => null, 'disposicion_lotes' => null, 'observaciones' => null]);

    $porId = array_column(misServicios(), null, 'id');

    expect($porId[$con])->toMatchArray(['limpieza' => 'algunos_obstaculos', 'disposicion_lotes' => 'separados', 'observaciones' => 'Entrar por el portón sur.'])
        ->and($porId[$sin])->toMatchArray(['limpieza' => null, 'disposicion_lotes' => null, 'observaciones' => null]);
});

/** La calificación del proveedor al cliente de la solicitud, como la deja `CalificarComoProveedor`. */
function servicioCalificaAlCliente(int $solicitudId, string $autorRol = 'proveedor', string $sujeto = 'cliente'): void
{
    DB::table('cal_calificaciones')->insert([
        'uuid_cliente' => (string) Str::uuid(), 'solicitud_id' => $solicitudId, 'proveedor_id' => 3, 'cliente_id' => 1,
        'autor_usuario_id' => 9, 'autor_rol' => $autorRol, 'sujeto_tipo' => $sujeto, 'sujeto_id' => 1, 'estrellas' => 5,
        'etiquetas' => '[]', 'estado' => 'visible', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('puede calificar al cliente mientras no lo calificó y el plazo de 7 días sigue abierto, aunque el cliente ya calificó', function () {
    $finalizada = servicioSolicitud('finalizada', 7, extra: ['finalizada_en' => now()->subDays(2)]);
    $calificadaPorElCliente = servicioSolicitud('calificada', 7, extra: ['finalizada_en' => now()->subDays(6)]);
    $rescindida = servicioSolicitud('cancelada', 7, extra: ['rescindida_por' => 'cliente', 'motivo_rescision' => 'No se presentó el equipo', 'rescindida_en' => now()->subDay()]);

    // La calificación del cliente al proveedor no cuenta: es de otro sentido.
    servicioCalificaAlCliente($calificadaPorElCliente, 'cliente', 'proveedor');

    $porId = array_column(misServicios(), null, 'id');

    expect($porId[$finalizada]['puede_calificar_cliente'])->toBeTrue()
        ->and($porId[$calificadaPorElCliente]['puede_calificar_cliente'])->toBeTrue()
        ->and($porId[$rescindida]['puede_calificar_cliente'])->toBeTrue();
});

test('deja de poder calificar al cliente cuando ya lo calificó', function () {
    $solicitud = servicioSolicitud('calificada', 7, extra: ['finalizada_en' => now()->subDay()]);

    expect(misServicios()[0]['puede_calificar_cliente'])->toBeTrue();

    servicioCalificaAlCliente($solicitud);

    expect(misServicios()[0]['puede_calificar_cliente'])->toBeFalse();
});

test('deja de poder calificar al cliente pasados los 7 días y nunca en un servicio activo, en reclamo o sin fecha', function () {
    $vencida = servicioSolicitud('finalizada', 7, extra: ['finalizada_en' => now()->subDays(8)]);
    $rescindidaVencida = servicioSolicitud('cancelada', 7, extra: ['rescindida_por' => 'proveedor', 'motivo_rescision' => 'El dron quedó en mantenimiento', 'rescindida_en' => now()->subDays(9)]);
    $activa = servicioSolicitud('adjudicada', 7);
    $enReclamo = servicioSolicitud('en_reclamo', 7, extra: ['finalizada_en' => now()->subDay()]);

    $porId = array_column(misServicios(), null, 'id');

    expect($porId[$vencida]['puede_calificar_cliente'])->toBeFalse()
        ->and($porId[$rescindidaVencida]['puede_calificar_cliente'])->toBeFalse()
        ->and($porId[$activa]['puede_calificar_cliente'])->toBeFalse()
        ->and($porId[$enReclamo]['puede_calificar_cliente'])->toBeFalse();
});

test('el bloque calificacion del servicio repite puede_calificar_cliente y suma vence_en y ya_califico', function () {
    $dentro = servicioSolicitud('finalizada', 7, extra: ['finalizada_en' => now()->subDays(2)]);
    $yaCalificada = servicioSolicitud('calificada', 7, extra: ['finalizada_en' => now()->subDay()]);
    $vencida = servicioSolicitud('finalizada', 7, extra: ['finalizada_en' => now()->subDays(8)]);
    $activa = servicioSolicitud('adjudicada', 7);
    servicioCalificaAlCliente($yaCalificada);

    $porId = array_column(misServicios(), null, 'id');

    expect($porId[$dentro]['calificacion'])->toMatchArray(['puede_calificar' => true, 'ya_califico' => false])
        ->and($porId[$dentro]['calificacion']['vence_en'])->not->toBeNull()
        ->and($porId[$yaCalificada]['calificacion'])->toMatchArray(['puede_calificar' => false, 'ya_califico' => true])
        ->and($porId[$vencida]['calificacion'])->toMatchArray(['puede_calificar' => false, 'ya_califico' => false])
        ->and($porId[$activa]['calificacion'])->toBe(['puede_calificar' => false, 'vence_en' => null, 'ya_califico' => false]);

    foreach ($porId as $servicio) {
        expect($servicio['puede_calificar_cliente'])->toBe($servicio['calificacion']['puede_calificar']);
    }
});
