<?php

use App\Dominios\Calificaciones\Aplicacion\EliminacionDePenalizaciones;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\ConfirmacionDePenalizacionesPorEliminacion;
use App\Dominios\Solicitudes\Aplicacion\DarDeBajaTodosMisTrabajos;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\Soporte\Ubicaciones;
use Tests\TestCase;

/*
 * «Dar de baja todos mis trabajos» al pedir eliminar la cuenta (ADR 0047 y 0099 §D), contra el esquema real
 * de solicitudes y calificaciones (SQLite en memoria). Sin HTTP (invariante 5 incluida: se prueba con la
 * cuenta ajena directo en el caso de uso).
 *
 * Mundo: cliente 1 (cuenta 900) y cliente 2 (cuenta 901, sin ficha real: simula un dato roto); proveedor 7
 * (titular 700) y proveedor 8 (titular 800, ajeno, sin trabajos).
 */

uses(TestCase::class);

const BC_CLIENTE = 900;
const BC_TITULAR = 700;
const BC_OTRO_TITULAR = 800;
const MOTIVO = 'Dejo de operar en la plataforma: elimino mi cuenta.';

function bcMundo(): void
{
    Ubicaciones::sembrar();
    Esquema::migrar([
        'create_plt_bitacoras_table',
        // El indicador de cuenta (ADR 0111) se recalcula al guardar la ficha.
        'create_sec_usuarios_table',
        'create_ind_posiciones_table',
        'create_sec_eliminaciones_table',
        'crea_sec_cuentas_revision',
        'create_prv_operadores_table',
        'agrega_ultima_actividad_a_sec_usuarios',
        'create_sol_clientes_table',
        'create_sol_solicitud_cambios_estado_table',
        'create_prv_proveedores_table',
        'create_cal_calificaciones_table',
        'create_cal_moderaciones_table',
        'agrega_republicacion_a_sol_solicitudes_servicio',
        'create_sol_terreno_fotos_table',
        'crea_sec_contactos_referencia',
        ...Esquema::PENALIZACIONES,
    ]);

    foreach (['cal_penalizaciones', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    Event::fake([SolicitudRescindida::class, SolicitudAbierta::class]);

    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => BC_CLIENTE, 'nombre' => 'Cliente Ana', 'telefono' => '70011122', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);

    // Publicar la copia exige la cuenta habilitada (ADR 0116).
    DB::table('sec_usuarios')->updateOrInsert(['id' => BC_CLIENTE], ['name' => 'Cliente Ana', 'username' => 'cliente.ana', 'password' => 'x', 'state' => true, 'tipo_cuenta' => 'cliente']);

    DB::table('sol_terrenos')->insert([
        'id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote Norte', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false,
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'created_at' => now(), 'updated_at' => now(),
    ]);

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([
        7 => new DatosProveedor(7, BC_TITULAR, 'tercero', 'Proveedor Siete', 'aprobado'),
        8 => new DatosProveedor(8, BC_OTRO_TITULAR, 'tercero', 'Proveedor Ocho', 'aprobado'),
    ]));
}

/** Una solicitud adjudicada a proveedor 7, con el `cliente_id` dado (1 = cliente real; otro = ficha inexistente). */
function bcSolicitud(int $clienteId = 1): int
{
    $id = DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '100.0000', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente',
        'ventana_desde' => now()->addDays(30)->toDateString(), 'ventana_hasta' => now()->addDays(35)->toDateString(), 'urgente' => false,
        'monto_estimado' => '11800.00', 'precio_ha_propuesto' => '118.0000', 'precio_ha_acordado' => '118.0000', 'estado' => 'adjudicada', 'proveedor_id' => 7, 'equipo_id' => 70,
        'adjudicada_en' => now()->subDay(), 'inicio_desde' => now()->addDays(30)->toDateString(), 'inicio_hasta' => now()->addDays(35)->toDateString(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('sol_solicitud_cambios_estado')->insert(['solicitud_id' => $id, 'estado_nuevo' => 'adjudicada', 'origen' => 'cliente', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

// --- Vista previa y seguridad (invariante 5) --------------------------------

test('la vista previa y la baja masiva son solo de los trabajos propios: la cuenta ajena no ve ni toca los de otro operador', function () {
    bcMundo();
    $id = bcSolicitud();

    $baja = app(DarDeBajaTodosMisTrabajos::class);

    expect($baja->vistaPrevia(BC_OTRO_TITULAR))->toBe(['trabajos' => 0, 'puntos' => 0, 'peso' => 0, 'detalle' => []])
        ->and($baja->ejecutar(BC_OTRO_TITULAR, MOTIVO))->toBe([]);

    expect(SolicitudServicio::query()->find($id)->estado->value)->toBe('adjudicada')
        ->and(Penalizacion::query()->count())->toBe(0);

    $propia = $baja->vistaPrevia(BC_TITULAR);
    expect($propia['trabajos'])->toBe(1)
        ->and($propia['detalle'][0]['solicitud_id'])->toBe($id)
        ->and($propia['detalle'][0]['causa'])->toBe('baja_de_la_cuenta');
});

// --- Atomicidad: todo o nada -------------------------------------------------

test('si un trabajo falla, ninguno queda dado de baja: todo o nada', function () {
    bcMundo();
    $ok = bcSolicitud(clienteId: 1);
    // Cliente 99 no tiene ficha real: al procesar este trabajo, `PartesDelServicio` revienta y la transacción entera revierte.
    $roto = bcSolicitud(clienteId: 99);

    $revento = false;
    try {
        app(DarDeBajaTodosMisTrabajos::class)->ejecutar(BC_TITULAR, MOTIVO);
    } catch (Throwable) {
        $revento = true;
    }

    expect($revento)->toBeTrue()
        ->and(SolicitudServicio::query()->find($ok)->estado->value)->toBe('adjudicada')
        ->and(SolicitudServicio::query()->find($roto)->estado->value)->toBe('adjudicada')
        ->and(Penalizacion::query()->count())->toBe(0)
        ->and(DB::table('sol_solicitudes_servicio')->count())->toBe(2);
});

// --- Penalización provisional: confirma o se descarta ------------------------

test('la penalización de la baja nace provisional y queda firme si la persona conserva la cuenta', function () {
    bcMundo();
    $id = bcSolicitud();

    app(DarDeBajaTodosMisTrabajos::class)->ejecutar(BC_TITULAR, MOTIVO);

    $penalizacion = Penalizacion::query()->where('solicitud_id', $id)->sole();
    expect($penalizacion->causa)->toBe('baja_de_la_cuenta')
        ->and($penalizacion->estado)->toBe('provisional')
        ->and($penalizacion->estadoEfectivo())->toBe('provisional');

    app(ConfirmacionDePenalizacionesPorEliminacion::class)->confirmarPorConservarLaCuenta(BC_TITULAR);

    $penalizacion->unsetRelation('resolucion');
    expect($penalizacion->resolucion?->decision)->toBe('confirmada')
        ->and($penalizacion->fresh()->estadoEfectivo())->toBe('firme');
});

test('la penalización de la baja se descarta (exonerada) si la eliminación se ejecuta', function () {
    bcMundo();
    $id = bcSolicitud();

    app(DarDeBajaTodosMisTrabajos::class)->ejecutar(BC_TITULAR, MOTIVO);
    app(EliminacionDePenalizaciones::class)->anonimizar(BC_TITULAR);

    $penalizacion = Penalizacion::query()->where('solicitud_id', $id)->sole();
    expect($penalizacion->resolucion?->decision)->toBe('exonerada')
        ->and($penalizacion->estadoEfectivo())->toBe('exonerada');

    // Idempotente: una segunda ejecución no revienta ni duplica la resolución.
    app(EliminacionDePenalizaciones::class)->anonimizar(BC_TITULAR);
    expect(Penalizacion::query()->where('solicitud_id', $id)->count())->toBe(1);
});

// --- Republicación automática -------------------------------------------------

test('la solicitud del cliente se republica sola cuando el operador da de baja el trabajo', function () {
    bcMundo();
    $id = bcSolicitud();

    $ids = app(DarDeBajaTodosMisTrabajos::class)->ejecutar(BC_TITULAR, MOTIVO);

    expect($ids)->toBe([$id]);

    $original = DB::table('sol_solicitudes_servicio')->find($id);
    expect($original->estado)->toBe('cancelada')
        ->and($original->rescision_causa)->toBe('baja_de_la_cuenta')
        ->and($original->republicada_en_id)->not->toBeNull();

    $copia = DB::table('sol_solicitudes_servicio')->find($original->republicada_en_id);
    expect($copia)->not->toBeNull()
        ->and($copia->cliente_id)->toBe(1)
        ->and($copia->estado)->toBe('abierta')
        ->and($copia->proveedor_id)->toBeNull();
});

test('la republicación automática de un cliente sancionado se salta sin error', function (string $sancion, ?string $copiaEn) {
    bcMundo();
    $id = bcSolicitud();

    if ($sancion === 'restriccion') {
        $restriccion = DB::table('cal_restricciones')->insertGetId(['sujeto_tipo' => 'cliente', 'cuenta_usuario_id' => BC_CLIENTE, 'solicitud_id' => $id, 'nivel' => 'suspension', 'puntos' => 6, 'motivo' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('cal_restriccion_resoluciones')->insert(['restriccion_id' => $restriccion, 'decision' => 'confirmada', 'desde' => now(), 'hasta' => now()->addDays(14), 'motivo' => 'x', 'autor_usuario_id' => 50, 'created_at' => now(), 'updated_at' => now()]);
    } elseif ($sancion === 'cuenta') {
        // Vetada o eliminada: la cuenta queda sin habilitar.
        DB::table('sec_usuarios')->where('id', BC_CLIENTE)->update(['state' => false]);
    } else {
        DB::table('sol_clientes')->where('id', 1)->update(['estado' => $sancion]);
    }
    Exceptions::fake();

    expect(app(DarDeBajaTodosMisTrabajos::class)->ejecutar(BC_TITULAR, MOTIVO))->toBe([$id]);

    Exceptions::assertNothingReported();
    Event::assertNotDispatched(SolicitudAbierta::class);
    $copia = DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $id)->first();
    expect($copia?->estado)->toBe($copiaEn);
})->with([
    'restricción: la copia queda en borrador para publicarla al levantarse' => ['restriccion', 'borrador'],
    'cuenta vetada o eliminada: no se copia ni es una falla' => ['cuenta', null],
    'suspendido: no se copia; la republica a mano al volver' => ['suspendido', null],
]);
