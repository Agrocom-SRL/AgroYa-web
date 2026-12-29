<?php

use App\Dominios\Calificaciones\Aplicacion\CalificarComoCliente;
use App\Dominios\Calificaciones\Aplicacion\CalificarComoProveedor;
use App\Dominios\Calificaciones\Aplicacion\EliminacionDePenalizaciones;
use App\Dominios\Calificaciones\Aplicacion\ResumirCalificacionesDelCliente;
use App\Dominios\Calificaciones\Contratos\DatosDeRescision;
use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Flota\Contratos\DatosIntegrantesEquipo;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Proveedores\Contratos\CalificacionDeProveedores;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Solicitudes\Aplicacion\CancelarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\EliminacionDeMotivosDeRescision;
use App\Dominios\Solicitudes\Aplicacion\FinalizarTrabajo;
use App\Dominios\Solicitudes\Aplicacion\RescindirSolicitud;
use App\Dominios\Solicitudes\Contratos\DatosServicio;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudCancelada;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizada;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\SolicitudesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CancelarSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RescindirSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\SolicitudServicioResource;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\TestCase;

/*
 * Rescisión (ADR 0052) y cierre del trabajo (ADR 0102), contra el esquema real de solicitudes y calificaciones
 * (SQLite en memoria); los módulos vecinos entran por sus contratos con datos de la prueba.
 *
 * Mundo: cliente 1 (cuenta 900), otro cliente 2 (cuenta 901), proveedor 7 (titular 700, operador 71 con
 * cuenta 710) y otro proveedor 8 (titular 800). Las solicitudes nacen `adjudicada` con proveedor 7.
 */

uses(TestCase::class);

const RC_CLIENTE = 900;
const RC_OTRO_CLIENTE = 901;
const RC_TITULAR = 700;
const RC_OPERADOR = 710;
const RC_OTRO_TITULAR = 800;
const MOTIVO_VALIDO = 'El dron quedó en reparación y no llegamos a la fecha.';

/** Doble de `CalificacionDeProveedores`: guarda lo último que recibió por proveedor. */
final class PromediosDelProveedor implements CalificacionDeProveedores
{
    /** @var array<int, array{promedio: string, conteo: int}> */
    public array $porProveedor = [];

    public function actualizar(int $proveedorId, string $promedio, int $conteo): void
    {
        $this->porProveedor[$proveedorId] = ['promedio' => $promedio, 'conteo' => $conteo];
    }
}

function rcMundo(): PromediosDelProveedor
{
    Esquema::migrar([
        'create_ntf_notificaciones_table',
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_prv_proveedores_table',
        'create_sol_solicitud_cambios_estado_table',
        'create_cal_calificaciones_table',
        'create_cal_moderaciones_table',
        ...Esquema::PENALIZACIONES,
        'create_sol_terreno_fotos_table',
        'create_sol_cliente_contactos_table',
        'create_sec_usuario_preferencias_table',
    ]);

    foreach (['cal_penalizaciones', 'cal_moderaciones', 'cal_calificaciones', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach ([[1, RC_CLIENTE, 'Cliente Ana'], [2, RC_OTRO_CLIENTE, 'Cliente Beto']] as [$id, $usuario, $nombre]) {
        DB::table('sol_clientes')->insert([
            'id' => $id, 'usuario_id' => $usuario, 'tipo' => 'persona', 'razon_social' => $nombre, 'estado' => 'aprobado',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    DB::table('sol_terrenos')->delete();
    DB::table('sol_terrenos')->insert([
        'id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote Norte', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, RC_TITULAR, 'tercero', 'Proveedor Siete', 'aprobado'),
            8 => new DatosProveedor(8, RC_OTRO_TITULAR, 'tercero', 'Proveedor Ocho', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, RC_OPERADOR, 'Operador Pedro', 'aprobado')],
    ));

    app()->instance(LecturaIntegrantesDeEquipo::class, new class implements LecturaIntegrantesDeEquipo
    {
        public function integrantes(int $equipoId): ?DatosIntegrantesEquipo
        {
            return new DatosIntegrantesEquipo($equipoId, 7, 71, 701, 'externo');
        }
    });

    $promedios = new PromediosDelProveedor;
    app()->instance(CalificacionDeProveedores::class, $promedios);

    // Lo que la negociación hace al oír estos hechos (cerrar ofertas, avisar) se prueba aparte.
    Event::fake([SolicitudRescindida::class, SolicitudFinalizada::class]);

    return $promedios;
}

/** Una solicitud del cliente 1 con proveedor 7 en el estado dado. */
function rcSolicitud(string $estado = 'adjudicada', string $hectareas = '100.0000', string $precio = '118.0000', ?Carbon $rescindidaEn = null, ?string $rescindidaPor = null, ?Carbon $finalizadaEn = null): int
{
    $id = DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => $hectareas, 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente',
        'ventana_desde' => '2026-12-01', 'ventana_hasta' => '2026-12-10', 'urgente' => false,
        'monto_estimado' => '12000.00', 'precio_ha_acordado' => $precio, 'estado' => $estado, 'proveedor_id' => 7, 'equipo_id' => 70,
        'rescindida_por' => $rescindidaPor, 'rescindida_en' => $rescindidaEn, 'finalizada_en' => $finalizadaEn,
        // Adjudicada ayer y con el inicio a 30 días: el tramo `anticipada` (peso 1), fuera de la gracia (ADR 0058).
        'adjudicada_en' => now()->subDay(), 'inicio_desde' => now()->addDays(30)->toDateString(), 'inicio_hasta' => now()->addDays(35)->toDateString(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('sol_solicitud_cambios_estado')->insert([
        'solicitud_id' => $id, 'estado_nuevo' => $estado, 'origen' => 'cliente', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

function rcEstrellas(int $estrellas, string $sujeto = 'proveedor'): array
{
    return ['uuid_cliente' => (string) Str::uuid(), 'sujeto_tipo' => $sujeto, 'estrellas' => $estrellas, 'etiquetas' => [], 'comentario' => 'Comentario'];
}

// --- Rescindir ------------------------------------------------------------

test('el cliente rescinde una solicitud adjudicada: queda cancelada, con su motivo y su penalización', function () {
    Event::fake([SolicitudRescindida::class]);
    rcMundo();
    $id = rcSolicitud('adjudicada');

    $solicitud = app(RescindirSolicitud::class)->ejecutar(RC_CLIENTE, $id, MOTIVO_VALIDO);

    expect($solicitud->estado->value)->toBe('cancelada')
        ->and($solicitud->rescindida_por->value)->toBe('cliente')
        ->and($solicitud->motivo_rescision)->toBe(MOTIVO_VALIDO)
        ->and($solicitud->motivo_cancelacion)->toBe(MOTIVO_VALIDO)
        ->and($solicitud->rescindida_en)->not->toBeNull()
        ->and($solicitud->proveedor_id)->toBe(7)
        ->and(Penalizacion::query()->where('solicitud_id', $id)->pluck('parte')->all())->toBe(['cliente'])
        ->and(DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->where('estado_nuevo', 'cancelada')->value('motivo'))->toBe(MOTIVO_VALIDO);

    Event::assertDispatched(SolicitudRescindida::class, fn (SolicitudRescindida $e): bool => $e->rescindidaPor === 'cliente' && $e->estadoPrevio === 'adjudicada' && $e->clienteUsuarioId === RC_CLIENTE && $e->proveedorId === 7);
});

test('el proveedor rescinde un servicio en ejecución, también desde la cuenta de su operador', function (int $usuario) {
    Event::fake([SolicitudRescindida::class]);
    rcMundo();
    $id = rcSolicitud('en_ejecucion');

    $solicitud = app(RescindirSolicitud::class)->ejecutar($usuario, $id, MOTIVO_VALIDO);

    expect($solicitud->estado->value)->toBe('cancelada')
        ->and($solicitud->rescindida_por->value)->toBe('proveedor')
        ->and($solicitud->cancelada_por->value)->toBe('proveedor')
        ->and(Penalizacion::query()->where('solicitud_id', $id)->value('parte'))->toBe('proveedor');

    Event::assertDispatched(SolicitudRescindida::class, fn (SolicitudRescindida $e): bool => $e->rescindidaPor === 'proveedor' && $e->estadoPrevio === 'en_ejecucion');
})->with([[RC_TITULAR], [RC_OPERADOR]]);

test('la penalización del proveedor cuenta como 1 estrella en su promedio y no escribe calificaciones', function () {
    $promedios = rcMundo();

    $finalizada = rcSolicitud('finalizada', finalizadaEn: Carbon::now()->subDay());
    app(CalificarComoCliente::class)->ejecutar(RC_CLIENTE, $finalizada, [rcEstrellas(5)]);
    expect($promedios->porProveedor[7])->toBe(['promedio' => '5.00', 'conteo' => 1]);

    $id = rcSolicitud('adjudicada');
    app(RescindirSolicitud::class)->ejecutar(RC_TITULAR, $id, MOTIVO_VALIDO);

    // (5 + 1) / 2 con el mismo peso del proveedor; el servicio rescindido cuenta en el conteo.
    expect($promedios->porProveedor[7])->toBe(['promedio' => '3.00', 'conteo' => 2])
        ->and(Calificacion::query()->where('solicitud_id', $id)->count())->toBe(0)
        ->and(app(PenalizacionesPorRescision::class)->rescisionesDelProveedor(7))->toBe(1)
        ->and(app(PenalizacionesPorRescision::class)->rescisionesDelProveedor(8))->toBe(0);
});

test('la penalización del cliente cuenta como 1 estrella en su promedio y en su resumen', function () {
    rcMundo();
    $finalizada = rcSolicitud('finalizada', finalizadaEn: Carbon::now()->subDay());
    app(CalificarComoProveedor::class)->ejecutar(RC_TITULAR, $finalizada, ['uuid_cliente' => (string) Str::uuid(), 'estrellas' => 5, 'etiquetas' => []]);

    $id = rcSolicitud('adjudicada');
    app(RescindirSolicitud::class)->ejecutar(RC_CLIENTE, $id, MOTIVO_VALIDO);

    $cliente = DB::table('sol_clientes')->where('id', 1)->first();
    $resumen = app(ResumirCalificacionesDelCliente::class)->ejecutar(RC_CLIENTE);

    expect((float) $cliente->calificacion_promedio)->toBe(3.0)
        ->and((int) $cliente->calificaciones_conteo)->toBe(2)
        ->and($resumen['calificacion_promedio'])->toBe('3.00')
        ->and($resumen['calificaciones_conteo'])->toBe(2)
        ->and($resumen['rescisiones'])->toBe(1)
        ->and($resumen['por_estrellas'])->toBe([5 => 1, 4 => 0, 3 => 0, 2 => 0, 1 => 1]);
});

test('quien no es parte del servicio lo ve como inexistente y nada cambia', function (int $usuario) {
    Event::fake([SolicitudRescindida::class]);
    rcMundo();
    $id = rcSolicitud('adjudicada');

    try {
        app(RescindirSolicitud::class)->ejecutar($usuario, $id, MOTIVO_VALIDO);
        $this->fail('debió rechazarse');
    } catch (SolicitudInvalida $excepcion) {
        expect($excepcion->esAjeno)->toBeTrue();
    }

    expect(SolicitudServicio::query()->find($id)->estado->value)->toBe('adjudicada')
        ->and(Penalizacion::query()->count())->toBe(0);
    Event::assertNotDispatched(SolicitudRescindida::class);
})->with([[RC_OTRO_CLIENTE], [RC_OTRO_TITULAR], [12345]]);

test('una solicitud que no existe responde como una ajena', function () {
    rcMundo();

    expect(fn () => app(RescindirSolicitud::class)->ejecutar(RC_CLIENTE, 9999, MOTIVO_VALIDO))->toThrow(SolicitudInvalida::class);
});

test('solo se rescinde un servicio adjudicado o en ejecución', function (string $estado) {
    Event::fake([SolicitudRescindida::class]);
    rcMundo();
    $id = rcSolicitud($estado);

    try {
        app(RescindirSolicitud::class)->ejecutar(RC_CLIENTE, $id, MOTIVO_VALIDO);
        $this->fail('debió rechazarse');
    } catch (EstadoNoPermiteAccion $excepcion) {
        expect($excepcion->codigo)->toBe('estado_no_permite_rescindir');
    }

    expect(SolicitudServicio::query()->find($id)->estado->value)->toBe($estado)
        ->and(Penalizacion::query()->count())->toBe(0);
    Event::assertNotDispatched(SolicitudRescindida::class);
})->with(['borrador', 'abierta', 'con_ofertas', 'finalizada', 'calificada', 'cancelada']);

test('el motivo tiene de 10 a 500 caracteres', function () {
    rcMundo();
    $id = rcSolicitud('adjudicada');

    foreach (['', '   ', 'No puedo', str_repeat('a', 501)] as $motivo) {
        expect(fn () => app(RescindirSolicitud::class)->ejecutar(RC_CLIENTE, $id, $motivo))->toThrow(SolicitudInvalida::class);
    }

    expect(SolicitudServicio::query()->find($id)->estado->value)->toBe('adjudicada');

    $regla = (new RescindirSolicitudRequest)->rules();
    $valida = fn (mixed $motivo): bool => ! Validator::make(['motivo' => $motivo], $regla)->fails();

    expect($valida('No puedo'))->toBeFalse()
        ->and($valida(null))->toBeFalse()
        ->and($valida(str_repeat('a', 501)))->toBeFalse()
        ->and($valida(str_repeat('a', 10)))->toBeTrue()
        ->and($valida(str_repeat('a', 500)))->toBeTrue();
});

test('la penalización se crea una sola vez por solicitud y parte', function () {
    $promedios = rcMundo();
    $id = rcSolicitud('adjudicada');
    app(RescindirSolicitud::class)->ejecutar(RC_TITULAR, $id, MOTIVO_VALIDO);

    // Un segundo pedido ya no encuentra la solicitud en un estado que admita rescindir...
    expect(fn () => app(RescindirSolicitud::class)->ejecutar(RC_TITULAR, $id, MOTIVO_VALIDO))->toThrow(EstadoNoPermiteAccion::class);

    // ...y el registro de la penalización es idempotente por sí mismo.
    $penalizaciones = app(PenalizacionesPorRescision::class);
    $datos = new DatosDeRescision($id, 'proveedor', RC_TITULAR, 1, 7, now()->subDay(), now()->addDays(30), false);
    expect($penalizaciones->penalizar($datos, 'propia', RC_TITULAR, MOTIVO_VALIDO))->toBeNull()
        ->and(Penalizacion::query()->where('solicitud_id', $id)->count())->toBe(1)
        ->and($promedios->porProveedor[7])->toBe(['promedio' => '1.00', 'conteo' => 1]);
});

test('después de adjudicar el cliente no cancela: la única salida es rescindir', function (string $estado) {
    rcMundo();
    $id = rcSolicitud($estado);

    try {
        app(CancelarSolicitud::class)->porCliente(RC_CLIENTE, $id, 'Quiero cancelar sin penalización');
        $this->fail('debió rechazarse');
    } catch (EstadoNoPermiteAccion $excepcion) {
        expect($excepcion->codigo)->toBe('usar_rescindir')
            ->and($excepcion->getMessage())->toContain('Rescindir trabajo');
    }

    expect(SolicitudServicio::query()->find($id)->estado->value)->toBe($estado);
})->with(['adjudicada', 'en_ejecucion']);

test('antes de adjudicar el cliente sigue cancelando con motivo y sin penalización', function (string $estado) {
    rcMundo();
    Event::fake([SolicitudCancelada::class]);
    $id = rcSolicitud($estado);

    $solicitud = app(CancelarSolicitud::class)->porCliente(RC_CLIENTE, $id, 'Se adelantó la lluvia');

    expect($solicitud->estado->value)->toBe('cancelada')
        ->and($solicitud->rescindida_por)->toBeNull()
        ->and(Penalizacion::query()->count())->toBe(0);
})->with(['borrador', 'abierta', 'con_ofertas']);

test('cancelar responde 409 usar_rescindir con el servicio adjudicado', function () {
    rcMundo();
    $id = rcSolicitud('adjudicada');
    $peticion = Request::create('/x', 'POST', ['motivo' => 'Quiero cancelar']);
    $cancelar = CancelarSolicitudRequest::createFrom($peticion);
    $cancelar->setContainer(app());
    $cancelar->setValidator(Validator::make(['motivo' => 'Quiero cancelar'], $cancelar->rules()));

    $respuesta = rcControlador(['solicitudes.solicitud.gestionar'], RC_CLIENTE)->cancelar($cancelar, $id);

    expect($respuesta->getStatusCode())->toBe(409)
        ->and(json_decode((string) $respuesta->getContent(), true)['codigo'])->toBe('usar_rescindir');
});

// --- Calificar tras una rescisión ------------------------------------------

test('el cliente califica al proveedor que rescindió', function () {
    $promedios = rcMundo();
    $id = rcSolicitud('adjudicada');
    app(RescindirSolicitud::class)->ejecutar(RC_TITULAR, $id, MOTIVO_VALIDO);

    $resultado = app(CalificarComoCliente::class)->ejecutar(RC_CLIENTE, $id, [rcEstrellas(2)]);

    // La penalización (1) y la calificación (2) del mismo servicio promedian 1.50 con el mismo peso.
    expect($resultado[0]['creada'])->toBeTrue()
        ->and($promedios->porProveedor[7])->toBe(['promedio' => '1.50', 'conteo' => 1])
        ->and(SolicitudServicio::query()->find($id)->estado->value)->toBe('cancelada');
});

test('el proveedor califica al cliente que rescindió sin que el cliente haya calificado antes', function () {
    rcMundo();
    $id = rcSolicitud('en_ejecucion');
    app(RescindirSolicitud::class)->ejecutar(RC_CLIENTE, $id, MOTIVO_VALIDO);

    $resultado = app(CalificarComoProveedor::class)->ejecutar(RC_TITULAR, $id, ['uuid_cliente' => (string) Str::uuid(), 'estrellas' => 2, 'etiquetas' => []]);

    expect($resultado['creada'])->toBeTrue()
        ->and(Calificacion::query()->where('solicitud_id', $id)->where('autor_rol', 'proveedor')->count())->toBe(1)
        ->and((float) DB::table('sol_clientes')->where('id', 1)->value('calificacion_promedio'))->toBe(1.5);
});

test('el plazo para calificar un servicio rescindido corre desde la rescisión', function () {
    rcMundo();
    $dentro = rcSolicitud('cancelada', rescindidaEn: Carbon::now()->subDays(6), rescindidaPor: 'proveedor');
    $vencida = rcSolicitud('cancelada', rescindidaEn: Carbon::now()->subDays(8), rescindidaPor: 'proveedor');

    expect(app(CalificarComoCliente::class)->ejecutar(RC_CLIENTE, $dentro, [rcEstrellas(3)]))->toHaveCount(1)
        ->and(fn () => app(CalificarComoCliente::class)->ejecutar(RC_CLIENTE, $vencida, [rcEstrellas(3)]))->toRechazarCon(CalificacionInvalida::class, 'calificaciones.errores.plazo_vencido')
        ->and(fn () => app(CalificarComoProveedor::class)->ejecutar(RC_TITULAR, $vencida, ['uuid_cliente' => (string) Str::uuid(), 'estrellas' => 3, 'etiquetas' => []]))->toRechazarCon(CalificacionInvalida::class, 'calificaciones.errores.plazo_vencido');
});

test('una cancelación común no se califica', function () {
    rcMundo();
    $id = rcSolicitud('cancelada');

    expect(fn () => app(CalificarComoCliente::class)->ejecutar(RC_CLIENTE, $id, [rcEstrellas(3)]))->toRechazarCon(CalificacionInvalida::class, 'calificaciones.errores.servicio_no_completado')
        ->and(fn () => app(CalificarComoProveedor::class)->ejecutar(RC_TITULAR, $id, ['uuid_cliente' => (string) Str::uuid(), 'estrellas' => 3, 'etiquetas' => []]))->toRechazarCon(CalificacionInvalida::class, 'calificaciones.errores.servicio_no_completado');
});

test('DatosServicio dice desde cuándo se califica', function () {
    $finalizada = new DatosServicio(1, 'finalizada', 1, 900, 'Ana', 7, 70, '1.0000', null, null, null, null, '2026-12-01T10:00:00+00:00');
    $calificada = new DatosServicio(1, 'calificada', 1, 900, 'Ana', 7, 70, '1.0000', null, null, null, null, '2026-12-01T10:00:00+00:00');
    $rescindida = new DatosServicio(1, 'cancelada', 1, 900, 'Ana', 7, 70, '1.0000', null, null, null, null, null, 'cliente', '2026-12-02T10:00:00+00:00');
    $cancelada = new DatosServicio(1, 'cancelada', 1, 900, 'Ana', 7, 70, '1.0000', null, null, null, null, null);

    expect($finalizada->calificableDesde())->toBe('2026-12-01T10:00:00+00:00')
        ->and($calificada->calificableDesde())->toBe('2026-12-01T10:00:00+00:00')
        ->and($rescindida->calificableDesde())->toBe('2026-12-02T10:00:00+00:00')
        ->and($cancelada->calificableDesde())->toBeNull();
});

// --- Finalizar el trabajo (ADR 0102) ------------------------------------------

test('finalizan el titular, el operador del equipo y, por las apps 1.0.2, el cliente, con el monto en decimal exacto', function (int $usuario, string $parte, string $estado) {
    Event::fake([SolicitudFinalizada::class]);
    rcMundo();
    // 1.0050 × 1.0000 = 1.005: a dos decimales, mitad hacia arriba, es 1.01 (con float daría 1.00).
    $id = rcSolicitud($estado, '1.0050', '1.0000');

    $solicitud = app(FinalizarTrabajo::class)->ejecutar($usuario, $id);
    $paso = DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->where('estado_nuevo', 'finalizada')->first();

    expect($solicitud->estado->value)->toBe('finalizada')
        ->and($solicitud->monto_final)->toBe('1.01')
        ->and($solicitud->hectareas_ejecutadas)->toBe('1.0050')
        ->and($solicitud->porcentaje_avance)->toBe('100.00')
        ->and($solicitud->finalizada_en)->not->toBeNull()
        ->and($solicitud->iniciada_en)->toBeNull()
        ->and($paso->origen)->toBe($parte)
        ->and((int) $paso->actor_usuario_id)->toBe($usuario);

    Event::assertDispatched(SolicitudFinalizada::class, fn (SolicitudFinalizada $e): bool => $e->montoFinal === '1.01' && $e->proveedorId === 7 && $e->clienteUsuarioId === RC_CLIENTE && $e->finalizadaPor === $parte);
})->with([
    'titular' => [RC_TITULAR, 'proveedor'],
    'operador del equipo' => [RC_OPERADOR, 'proveedor'],
    'cliente con la app 1.0.2' => [RC_CLIENTE, 'cliente'],
])->with(['adjudicada', 'en_ejecucion']);

test('finalizar con hectáreas y precio grandes no pierde decimales', function () {
    rcMundo();
    $id = rcSolicitud('adjudicada', '33.3333', '118.1250');

    // 33.3333 × 118.1250 = 3937.4960625 → 3937.50
    expect(app(FinalizarTrabajo::class)->ejecutar(RC_TITULAR, $id)->monto_final)->toBe('3937.50');
});

test('el cierre del operador abre el plazo para que se califiquen las dos partes', function () {
    $promedios = rcMundo();
    $id = rcSolicitud('adjudicada');
    app(FinalizarTrabajo::class)->ejecutar(RC_OPERADOR, $id);

    expect(app(CalificarComoCliente::class)->ejecutar(RC_CLIENTE, $id, [rcEstrellas(4)]))->toHaveCount(1)
        ->and(app(CalificarComoProveedor::class)->ejecutar(RC_TITULAR, $id, ['uuid_cliente' => (string) Str::uuid(), 'estrellas' => 5, 'etiquetas' => []])['creada'])->toBeTrue()
        ->and($promedios->porProveedor[7]['promedio'])->toBe('4.00');
});

test('un trabajo que no está adjudicado ni en ejecución no se finaliza', function (string $estado) {
    rcMundo();
    $id = rcSolicitud($estado);

    foreach ([RC_TITULAR, RC_CLIENTE] as $usuario) {
        try {
            app(FinalizarTrabajo::class)->ejecutar($usuario, $id);
            $this->fail('debió rechazarse');
        } catch (EstadoNoPermiteAccion $excepcion) {
            expect($excepcion->codigo)->toBe('estado_no_permite_finalizar');
        }
    }
})->with(['abierta', 'finalizada', 'calificada', 'cancelada']);

test('un segundo cierre se rechaza, no repite el aviso ni el paso del historial', function () {
    rcMundo();
    $id = rcSolicitud('adjudicada');
    app(FinalizarTrabajo::class)->ejecutar(RC_OPERADOR, $id);
    $finalizadaEn = DB::table('sol_solicitudes_servicio')->where('id', $id)->value('finalizada_en');

    foreach ([RC_TITULAR, RC_CLIENTE] as $usuario) {
        expect(fn () => app(FinalizarTrabajo::class)->ejecutar($usuario, $id))->toThrow(EstadoNoPermiteAccion::class);
    }

    Event::assertDispatchedTimes(SolicitudFinalizada::class, 1);
    expect(DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->where('estado_nuevo', 'finalizada')->count())->toBe(1)
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('finalizada_en'))->toBe($finalizadaEn);
});

test('quien no es parte no finaliza y ve la solicitud como inexistente', function () {
    rcMundo();
    $id = rcSolicitud('adjudicada');

    foreach ([RC_OTRO_CLIENTE, RC_OTRO_TITULAR] as $usuario) {
        expect(fn () => app(FinalizarTrabajo::class)->ejecutar($usuario, $id))->toThrow(SolicitudInvalida::class);
    }

    expect(fn () => app(FinalizarTrabajo::class)->ejecutar(RC_TITULAR, 999999))->toThrow(SolicitudInvalida::class)
        ->and(SolicitudServicio::query()->find($id)->estado->value)->toBe('adjudicada');
});

// --- Eliminación de cuenta --------------------------------------------------

test('al eliminar la cuenta de quien rescindió se anonimiza el motivo y se conserva la penalización', function () {
    $promedios = rcMundo();
    $id = rcSolicitud('adjudicada');
    $otra = rcSolicitud('adjudicada');
    app(RescindirSolicitud::class)->ejecutar(RC_TITULAR, $id, MOTIVO_VALIDO);
    app(RescindirSolicitud::class)->ejecutar(RC_CLIENTE, $otra, 'Otro motivo con datos de la persona.');

    foreach ([EliminacionDePenalizaciones::class, EliminacionDeMotivosDeRescision::class] as $participante) {
        app($participante)->anonimizar(RC_TITULAR);
        app($participante)->anonimizar(RC_TITULAR);
    }

    $solicitud = DB::table('sol_solicitudes_servicio')->find($id);
    $historial = DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->where('estado_nuevo', 'cancelada')->value('motivo');

    expect(DB::table('cal_penalizaciones')->where('solicitud_id', $id)->value('motivo'))->toBe('[motivo eliminado]')
        ->and($solicitud->motivo_rescision)->toBe('[motivo eliminado]')
        ->and($solicitud->motivo_cancelacion)->toBe('[motivo eliminado]')
        ->and($solicitud->rescindida_por)->toBe('proveedor')
        ->and($historial)->toBe('[motivo eliminado]')
        ->and(Penalizacion::query()->where('solicitud_id', $id)->count())->toBe(1)
        ->and($promedios->porProveedor[7]['promedio'])->toBe('1.00')
        // La rescisión del cliente no se toca.
        ->and(DB::table('cal_penalizaciones')->where('solicitud_id', $otra)->value('motivo'))->toBe('Otro motivo con datos de la persona.')
        ->and(DB::table('sol_solicitudes_servicio')->find($otra)->motivo_rescision)->toBe('Otro motivo con datos de la persona.');
});

// --- La puerta HTTP ---------------------------------------------------------

/** El controlador con una identidad que concede solo los permisos dados. */
function rcControlador(array $permisos, int $usuarioId): SolicitudesController
{
    app()->instance(IdentidadOperarioToken::class, new class($permisos) implements IdentidadOperarioToken
    {
        public function __construct(private readonly array $permisos) {}

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function tienePermiso(Request $request, string $codigo): bool
        {
            return in_array($codigo, $this->permisos, true);
        }
    });

    Auth::guard('sanctum')->setUser((new User)->forceFill(['id' => $usuarioId]));

    return app(SolicitudesController::class);
}

function rcPeticion(array $cuerpo): RescindirSolicitudRequest
{
    $peticion = RescindirSolicitudRequest::create('/api/solicitudes/1/rescindir', 'POST', $cuerpo);
    $peticion->setContainer(app());
    $peticion->setValidator(Validator::make($cuerpo, $peticion->rules()));

    return $peticion;
}

test('rescindir responde 200 con la solicitud, 404 al que no es parte, 409 con su código y 403 sin rol', function () {
    rcMundo();
    Event::fake([SolicitudRescindida::class]);
    $id = rcSolicitud('adjudicada');

    $ajena = rcControlador(['solicitudes.solicitud.gestionar'], RC_OTRO_CLIENTE)->rescindir(rcPeticion(['motivo' => MOTIVO_VALIDO]), $id);
    expect($ajena->getStatusCode())->toBe(404);

    $ok = rcControlador(['solicitudes.solicitud.gestionar'], RC_CLIENTE)->rescindir(rcPeticion(['motivo' => MOTIVO_VALIDO]), $id);
    $cuerpo = json_decode((string) $ok->getContent(), true)['solicitud'];

    expect($ok->getStatusCode())->toBe(200)
        ->and($cuerpo)->toMatchArray(['estado' => 'cancelada', 'rescindida_por' => 'cliente', 'motivo_rescision' => MOTIVO_VALIDO, 'cancelada_por' => 'cliente'])
        ->and($cuerpo['rescindida_en'])->not->toBeNull();

    $conflicto = rcControlador(['solicitudes.solicitud.gestionar'], RC_CLIENTE)->rescindir(rcPeticion(['motivo' => MOTIVO_VALIDO]), $id);
    expect($conflicto->getStatusCode())->toBe(409)
        ->and(json_decode((string) $conflicto->getContent(), true)['codigo'])->toBe('estado_no_permite_rescindir');

    expect(fn () => rcControlador([], RC_CLIENTE)->rescindir(rcPeticion(['motivo' => MOTIVO_VALIDO]), $id))->toThrow(HttpException::class);
});

test('rescindir lo acepta el rol de proveedor con el permiso de ofertar', function () {
    rcMundo();
    Event::fake([SolicitudRescindida::class]);
    $id = rcSolicitud('en_ejecucion');

    $respuesta = rcControlador(['negociacion.oferta.proveedor'], RC_TITULAR)->rescindir(rcPeticion(['motivo' => MOTIVO_VALIDO]), $id);

    expect($respuesta->getStatusCode())->toBe(200)
        ->and(json_decode((string) $respuesta->getContent(), true)['solicitud']['rescindida_por'])->toBe('proveedor');
});

test('finalizar responde 200 al proveedor y al cliente 1.0.2, 409 con su código, 404 al ajeno y 403 sin rol', function (string $permiso, int $usuario, int $ajeno) {
    rcMundo();
    $id = rcSolicitud('adjudicada', '10.0000', '100.0000');
    $finalizar = fn (array $permisos, int $cuenta) => rcControlador($permisos, $cuenta)->finalizar(Request::create('/x', 'POST'), $id);

    expect(fn () => $finalizar([], $usuario))->toThrow(HttpException::class)
        ->and($finalizar([$permiso], $ajeno)->getStatusCode())->toBe(404);

    $ok = $finalizar([$permiso], $usuario);

    expect($ok->getStatusCode())->toBe(200)
        ->and(json_decode((string) $ok->getContent(), true)['solicitud'])->toMatchArray(['estado' => 'finalizada', 'monto_final' => '1000.00', 'hectareas_ejecutadas' => '10.0000']);

    $conflicto = $finalizar([$permiso], $usuario);
    expect($conflicto->getStatusCode())->toBe(409)
        ->and(json_decode((string) $conflicto->getContent(), true)['codigo'])->toBe('estado_no_permite_finalizar');
})->with([
    'titular' => ['negociacion.oferta.proveedor', RC_TITULAR, RC_OTRO_TITULAR],
    'operador' => ['negociacion.oferta.proveedor', RC_OPERADOR, RC_OTRO_TITULAR],
    'cliente 1.0.2' => ['solicitudes.solicitud.gestionar', RC_CLIENTE, RC_OTRO_CLIENTE],
]);

// --- El motivo de la rescisión en el historial (fuga del paso, decisión del 21/12/2026) ------------

test('el proveedor rescinde: el cliente no ve el motivo, ni suelto ni en el paso del historial', function () {
    rcMundo();
    Event::fake([SolicitudRescindida::class]);
    $id = rcSolicitud('adjudicada');

    rcControlador(['negociacion.oferta.proveedor'], RC_TITULAR)->rescindir(rcPeticion(['motivo' => MOTIVO_VALIDO]), $id);

    // La petición del cliente es nueva: evita que el resource reutilice en su caché por-petición
    // el `cliente_id_de_la_cuenta` que calculó para el proveedor que rescindió.
    $peticionDelCliente = Request::create('/x', 'GET');
    app()->instance('request', $peticionDelCliente);
    $respuesta = rcControlador(['solicitudes.solicitud.gestionar'], RC_CLIENTE)->show($peticionDelCliente, $id);
    $cuerpo = json_decode((string) $respuesta->getContent(), true)['solicitud'];
    $paso = collect($cuerpo['historial'])->firstWhere('estado_nuevo', 'cancelada');

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($cuerpo['motivo_rescision'])->toBeNull()
        ->and($paso)->not->toBeNull()
        ->and($paso['motivo'])->toBeNull()
        // El dato completo sigue en la tabla, para el panel y la bitácora (invariante 9).
        ->and(DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->where('estado_nuevo', 'cancelada')->value('motivo'))->toBe(MOTIVO_VALIDO);
});

test('el cliente rescinde: el mismo resource que arma el proveedor no le muestra el motivo', function () {
    rcMundo();
    Event::fake([SolicitudRescindida::class]);
    $id = rcSolicitud('adjudicada');

    rcControlador(['solicitudes.solicitud.gestionar'], RC_CLIENTE)->rescindir(rcPeticion(['motivo' => MOTIVO_VALIDO]), $id);

    Auth::guard('sanctum')->setUser((new User)->forceFill(['id' => RC_TITULAR]));
    $solicitud = SolicitudServicio::with('historial')->findOrFail($id);
    $vistoPorElProveedor = (new SolicitudServicioResource($solicitud))->toArray(Request::create('/x', 'GET'));
    $paso = collect($vistoPorElProveedor['historial'])->firstWhere('estado_nuevo', 'cancelada');

    expect($vistoPorElProveedor['motivo_rescision'])->toBeNull()
        ->and($paso['motivo'])->toBeNull();
});

test('quien rescinde ve su propio motivo, también en el paso del historial', function () {
    rcMundo();
    Event::fake([SolicitudRescindida::class]);
    $id = rcSolicitud('adjudicada');

    $respuesta = rcControlador(['solicitudes.solicitud.gestionar'], RC_CLIENTE)->rescindir(rcPeticion(['motivo' => MOTIVO_VALIDO]), $id);
    $cuerpo = json_decode((string) $respuesta->getContent(), true)['solicitud'];
    $paso = collect($cuerpo['historial'])->firstWhere('estado_nuevo', 'cancelada');

    expect($cuerpo['motivo_rescision'])->toBe(MOTIVO_VALIDO)
        ->and($paso['motivo'])->toBe(MOTIVO_VALIDO);
});

test('de mutuo acuerdo: las dos partes ven el motivo, también en el paso del historial', function () {
    rcMundo();
    $id = rcSolicitud('cancelada', rescindidaPor: 'mutuo', rescindidaEn: now());
    DB::table('sol_solicitudes_servicio')->where('id', $id)->update(['motivo_rescision' => MOTIVO_VALIDO, 'motivo_cancelacion' => MOTIVO_VALIDO]);
    // El único paso que `rcSolicitud` deja al crear la fila ya es el de `cancelada`; se completa con quién confirmó y el motivo.
    DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->where('estado_nuevo', 'cancelada')
        ->update(['origen' => 'proveedor', 'motivo' => MOTIVO_VALIDO]);

    $solicitud = SolicitudServicio::with('historial')->findOrFail($id);

    foreach ([RC_CLIENTE, RC_TITULAR] as $usuarioId) {
        Auth::guard('sanctum')->setUser((new User)->forceFill(['id' => $usuarioId]));
        $visto = (new SolicitudServicioResource($solicitud))->toArray(Request::create('/x', 'GET'));
        $paso = collect($visto['historial'])->firstWhere('estado_nuevo', 'cancelada');

        expect($visto['motivo_rescision'])->toBe(MOTIVO_VALIDO)
            ->and($paso['motivo'])->toBe(MOTIVO_VALIDO);
    }
});

function rcSancionar(int $solicitudId): void
{
    foreach ([RC_CLIENTE, RC_TITULAR] as $usuario) {
        $id = DB::table('cal_restricciones')->insertGetId(['sujeto_tipo' => 'cliente', 'cuenta_usuario_id' => $usuario, 'solicitud_id' => $solicitudId, 'nivel' => 'suspension', 'puntos' => 6, 'motivo' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('cal_restriccion_resoluciones')->insert(['restriccion_id' => $id, 'decision' => 'confirmada', 'desde' => now(), 'hasta' => now()->addDays(14), 'motivo' => 'x', 'autor_usuario_id' => 50, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('sol_clientes')->where('id', 1)->update(['estado' => 'suspendido']);
}

test('con las dos partes sancionadas el trabajo adjudicado se termina y ambas califican', function () {
    rcMundo();
    $id = rcSolicitud('en_ejecucion');
    rcSancionar($id);

    expect(app(FinalizarTrabajo::class)->ejecutar(RC_TITULAR, $id)->estado->value)->toBe('finalizada')
        ->and(app(CalificarComoCliente::class)->ejecutar(RC_CLIENTE, $id, [rcEstrellas(4)]))->toHaveCount(1)
        ->and(app(CalificarComoProveedor::class)->ejecutar(RC_TITULAR, $id, ['uuid_cliente' => (string) Str::uuid(), 'estrellas' => 5, 'etiquetas' => []])['creada'])->toBeTrue();
});

test('la parte sancionada puede rescindir su trabajo adjudicado', function (int $usuario) {
    rcMundo();
    $id = rcSolicitud();
    rcSancionar($id);

    expect(app(RescindirSolicitud::class)->ejecutar($usuario, $id, MOTIVO_VALIDO)->estado->value)->toBe('cancelada');
})->with([[RC_CLIENTE], [RC_TITULAR]]);
