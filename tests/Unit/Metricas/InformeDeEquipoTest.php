<?php

use App\Dominios\Metricas\Aplicacion\ArmarInformeDeEquipo;
use App\Dominios\Metricas\Dominio\PeriodoDeInforme;
use App\Dominios\Metricas\Infraestructura\Http\Controllers\Web\MetricasController;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * El informe del equipo Agrocom frente a los independientes: cifras con datos conocidos contra el ESQUEMA REAL (las migraciones,
 * en SQLite en memoria). Cubre los límites del periodo, un operador sin actividad, un trabajo rescindido y hectáreas con decimales.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_departamentos_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_flo_drones_table',
        'create_prv_proveedores_table', 'renombra_razon_social_a_nombre', 'agrega_es_de_agrocom_a_prv_proveedores',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_solicitud_avisos_table',
        'create_neg_cancelaciones_table',
        'create_sol_solicitud_cambios_estado_table',
        'create_cal_calificaciones_table',
        'create_rcl_reclamos_table',
        'create_rcl_resoluciones_table',
        'crea_vistas_de_metricas',
        'crea_vistas_de_actividad_por_operador',
    ]);

    foreach (['neg_solicitud_avisos', 'neg_ofertas', 'sol_solicitudes_servicio', 'prv_proveedores'] as $tabla) {
        DB::table($tabla)->delete();
    }

    // 1 y 2 son del equipo (propio y marcado); 3 y 4, independientes; 5 es del equipo y no tiene actividad.
    foreach ([1 => ['propio', false], 2 => ['independiente', true], 3 => ['independiente', false], 4 => ['independiente', false], 5 => ['independiente', true]] as $id => [$tipo, $marca]) {
        DB::table('prv_proveedores')->insert(['id' => $id, 'tipo' => $tipo, 'es_de_agrocom' => $marca, 'nombre' => "Operador {$id}", 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    }
});

function informeAdjudicado(int $proveedor, string $hectareas, string $adjudicada, array $atributos = []): int
{
    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => $hectareas, 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'urgente' => false,
        'estado' => 'adjudicada', 'proveedor_id' => $proveedor, 'adjudicada_en' => $adjudicada, 'created_at' => $adjudicada, 'updated_at' => $adjudicada,
        ...$atributos,
    ]);
}

function informeAviso(int $proveedor, string $cuando, int $solicitud): void
{
    DB::table('neg_solicitud_avisos')->insert(['solicitud_id' => $solicitud, 'proveedor_id' => $proveedor, 'usuario_id' => $proveedor * 100, 'avisado_en' => $cuando, 'created_at' => $cuando, 'updated_at' => $cuando]);
}

function informeOferta(int $proveedor, string $cuando, int $solicitud, string $autor = 'proveedor', int $numero = 1): void
{
    DB::table('neg_ofertas')->insert([
        'uuid_cliente' => (string) Str::uuid(), 'solicitud_id' => $solicitud, 'proveedor_id' => $proveedor, 'numero' => $numero, 'autor' => $autor,
        'tipo' => 'acepta_propuesta', 'precio_ha' => '120.0000', 'monto_estimado' => '12000.00', 'estado' => 'retirada',
        'vence_en' => Carbon::parse($cuando)->addDay(), 'created_at' => $cuando, 'updated_at' => $cuando,
    ]);
}

/** El periodo del 1 al 31 de octubre en La Paz (UTC-4): de 2026-10-01 04:00:00 a 2026-11-01 03:59:59 UTC. */
function informeDeOctubre(): array
{
    return app(ArmarInformeDeEquipo::class)->ejecutar(PeriodoDeInforme::de('2026-10-01', '2026-10-31', new DateTimeImmutable('2026-12-30 12:00:00'), 'America/La_Paz'));
}

test('por defecto son los últimos 90 días completos y las fechas al revés o ilegibles no rompen', function () {
    $ahora = new DateTimeImmutable('2026-12-30 02:00:00', new DateTimeZone('UTC'));
    $porDefecto = PeriodoDeInforme::de(null, 'ayer', $ahora, 'America/La_Paz');
    $alReves = PeriodoDeInforme::de('2026-10-31', '2026-10-01', $ahora, 'UTC');

    expect([$porDefecto->desde, $porDefecto->hasta])->toBe(['2026-10-01', '2026-12-29'])
        ->and($porDefecto->inicio->format('Y-m-d H:i:s'))->toBe('2026-10-01 04:00:00')
        ->and($porDefecto->fin->format('Y-m-d H:i:s'))->toBe('2026-12-30 03:59:59')
        ->and([$alReves->desde, $alReves->hasta])->toBe(['2026-10-01', '2026-10-31']);
});

test('cuenta avisos, ofertas y adjudicados por grupo, con los límites del periodo y hectáreas exactas', function () {
    $primero = informeAdjudicado(1, '100.1000', '2026-10-01 04:00:00');
    informeAdjudicado(2, '0.2000', '2026-11-01 03:59:59', ['estado' => 'cancelada', 'cancelada_por' => 'cliente', 'motivo_cancelacion' => 'x', 'rescindida_en' => '2026-11-02 00:00:00', 'rescindida_por' => 'cliente']);
    informeAdjudicado(3, '33.3333', '2026-10-15 12:00:00');
    informeAdjudicado(3, '66.6666', '2026-10-16 12:00:00');
    // Fuera del periodo por un segundo, a cada lado.
    informeAdjudicado(1, '999.0000', '2026-10-01 03:59:59');
    informeAdjudicado(4, '999.0000', '2026-11-01 04:00:00');

    informeAviso(3, '2026-10-01 04:00:00', $primero);
    informeAviso(5, '2026-09-01 00:00:00', $primero);
    informeAviso(4, '2026-10-10 00:00:00', $primero);
    informeOferta(3, '2026-10-10 00:00:00', $primero);
    informeOferta(3, '2026-10-11 00:00:00', $primero, 'cliente', 2);
    informeOferta(3, '2026-11-01 04:00:00', $primero, 'proveedor', 3);

    $informe = informeDeOctubre();

    expect($informe['equipo'])->toBe(['activos' => 2, 'trabajos' => 2, 'hectareas' => '100.3000', 'hectareas_por_operador' => '50.15'])
        ->and($informe['independientes'])->toBe(['activos' => 2, 'trabajos' => 2, 'hectareas' => '99.9999', 'hectareas_por_operador' => '50.00'])
        ->and(array_column($informe['operadores'], 'proveedor_id'))->toBe([1, 3, 2, 4])
        ->and($informe['operadores'][1])->toBe(['proveedor_id' => 3, 'nombre' => 'Operador 3', 'del_equipo' => false, 'avisos' => 1, 'ofertas' => 1, 'trabajos' => 2, 'hectareas' => '99.9999'])
        ->and($informe['operadores'][3])->toMatchArray(['proveedor_id' => 4, 'avisos' => 1, 'trabajos' => 0, 'hectareas' => '0.0000']);
});

test('sin actividad no hay operadores ni se divide entre cero', function () {
    $informe = informeDeOctubre();

    expect($informe['operadores'])->toBe([])
        ->and($informe['equipo'])->toBe(['activos' => 0, 'trabajos' => 0, 'hectareas' => '0.0000', 'hectareas_por_operador' => null]);
});

test('sin el permiso de métricas responde 403', function () {
    $autorizacion = Mockery::mock(AutorizacionPanelWeb::class);
    $autorizacion->shouldReceive('tienePermiso')->once()->with(Mockery::type(Request::class), 'metricas.panel.ver')->andReturnFalse();
    app()->instance(AutorizacionPanelWeb::class, $autorizacion);

    expect(fn () => app()->call([app(MetricasController::class), 'equipo']))
        ->toThrow(fn (HttpException $error) => expect($error->getStatusCode())->toBe(403));
});
