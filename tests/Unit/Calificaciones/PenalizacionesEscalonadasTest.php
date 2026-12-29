<?php

use App\Dominios\Calificaciones\Aplicacion\CalcularCumplimiento;
use App\Dominios\Calificaciones\Aplicacion\RegistrarEvidenciaDeRescision;
use App\Dominios\Calificaciones\Aplicacion\ReincidenciaDeLaCuenta;
use App\Dominios\Calificaciones\Aplicacion\ResolverPenalizacion;
use App\Dominios\Calificaciones\Aplicacion\ResolverRestriccion;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Restriccion;
use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use App\Dominios\Flota\Contratos\DatosIntegrantesEquipo;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Proveedores\Contratos\CalificacionDeProveedores;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Aplicacion\ConsultarConsecuenciaDeRescision;
use App\Dominios\Solicitudes\Aplicacion\MarcarTrabajoIniciado;
use App\Dominios\Solicitudes\Aplicacion\ReprogramarInicio;
use App\Dominios\Solicitudes\Aplicacion\RescindirDeComunAcuerdo;
use App\Dominios\Solicitudes\Aplicacion\RescindirSolicitud;
use App\Dominios\Solicitudes\Aplicacion\VigilarPlazosDelTrabajo;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\TestCase;

/*
 * Rescisión escalonada (ADR 0058) contra el esquema real: los tramos, las causas, la reprogramación, la marca «Trabajo
 * iniciado», el mutuo acuerdo, el cumplimiento y la propuesta de suspensión por reincidencia. Mundo: cliente 1 (cuenta
 * 900), proveedor 7 (titular 700, operador 71 con cuenta 710) y administrador 1 (cuenta 50).
 */

uses(TestCase::class);

const PE_CLIENTE = 900;
const PE_TITULAR = 700;
const PE_OPERADOR = 710;
const PE_ADMIN = 50;
const PE_MOTIVO = 'El dron quedó en reparación y no llegamos a la fecha.';

final class PromediosDePenalizaciones implements CalificacionDeProveedores
{
    /** @var array<int, array{promedio: string, conteo: int}> */
    public array $porProveedor = [];

    public function actualizar(int $proveedorId, string $promedio, int $conteo): void
    {
        $this->porProveedor[$proveedorId] = ['promedio' => $promedio, 'conteo' => $conteo];
    }
}

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_flo_drones_table',
        'create_prv_proveedores_table',
        'create_sol_solicitud_cambios_estado_table',
        'create_cal_calificaciones_table',
        'create_cal_moderaciones_table',
        ...Esquema::PENALIZACIONES,
        'create_sol_terreno_fotos_table',
        'create_sol_cliente_contactos_table',
        'create_sec_usuario_preferencias_table',
    ]);

    foreach (['cal_restriccion_apelaciones', 'cal_restriccion_resoluciones', 'cal_restricciones', 'cal_penalizacion_evidencias', 'cal_penalizacion_resoluciones', 'cal_penalizaciones', 'cal_moderaciones', 'cal_calificaciones', 'sol_reprogramaciones', 'sol_rescisiones_mutuas', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => PE_CLIENTE, 'tipo' => 'persona', 'razon_social' => 'Cliente Ana', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [7 => new DatosProveedor(7, PE_TITULAR, 'tercero', 'Proveedor Siete', 'aprobado')],
        [71 => new DatosOperador(71, 7, PE_OPERADOR, 'Operador Pedro', 'aprobado')],
    ));
    app()->instance(LecturaIntegrantesDeEquipo::class, new class implements LecturaIntegrantesDeEquipo
    {
        public function integrantes(int $equipoId): ?DatosIntegrantesEquipo
        {
            return new DatosIntegrantesEquipo($equipoId, 7, 71, 701, 'externo');
        }
    });
    app()->instance(CalificacionDeProveedores::class, new PromediosDePenalizaciones);

    Event::fake([SolicitudRescindida::class, AvisoDeCuenta::class]);
    Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00'));
});

afterEach(fn () => Carbon::setTestNow());

/** Una solicitud `adjudicada` hace `$horas` horas, con el inicio que se pida (null: sin rango). */
function peSolicitud(int $horas = 24, ?string $desde = null, ?string $hasta = null, string $estado = 'adjudicada', ?Carbon $iniciada = null): int
{
    $id = DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '100.0000', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente',
        'ventana_desde' => '2026-12-01', 'ventana_hasta' => '2026-12-10', 'urgente' => false, 'monto_estimado' => '12000.00',
        'precio_ha_acordado' => '118.0000', 'estado' => $estado, 'proveedor_id' => 7, 'equipo_id' => 70,
        'adjudicada_en' => now()->subHours($horas), 'inicio_desde' => $desde, 'inicio_hasta' => $hasta, 'iniciada_en' => $iniciada,
        'iniciada_por' => $iniciada === null ? null : 'cliente', 'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('sol_solicitud_cambios_estado')->insert(['solicitud_id' => $id, 'estado_nuevo' => $estado, 'origen' => 'cliente', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

function peRescindir(int $usuario, int $solicitud, string $causa = 'propia'): Penalizacion
{
    app(RescindirSolicitud::class)->ejecutar($usuario, $solicitud, PE_MOTIVO, $causa);

    return Penalizacion::query()->where('solicitud_id', $solicitud)->firstOrFail();
}

// --- Tramos ---------------------------------------------------------------------------------------------------

test('cada tramo fija su peso y sus puntos', function (int $horas, ?string $desde, ?Carbon $iniciada, string $tramo, int $peso) {
    $id = peSolicitud($horas, $desde, $desde === null ? null : '2026-12-30', iniciada: $iniciada);

    $penalizacion = peRescindir(PE_CLIENTE, $id);

    expect($penalizacion->tramo)->toBe($tramo)
        ->and($penalizacion->peso)->toBe($peso)
        ->and($penalizacion->puntos)->toBe($peso)
        ->and($penalizacion->estado)->toBe('firme')
        ->and($penalizacion->causa)->toBe('propia');
})->with([
    'gracia: hasta 2 h desde la adjudicación' => [1, '2026-12-20', null, 'gracia', 0],
    'anticipada: faltan más de 72 h' => [24, '2026-12-20', null, 'anticipada', 1],
    'cercana: faltan 72 h o menos' => [24, '2026-12-12', null, 'cercana', 2],
    'cercana: el rango ya abrió y no se marcó iniciado' => [24, '2026-12-09', null, 'cercana', 2],
    'iniciada: ya se marcó «Trabajo iniciado»' => [24, '2026-12-09', Carbon::parse('2026-12-09 10:00:00'), 'iniciada', 3],
]);

test('la gracia no suma estrellas ni puntos y no cuenta para la reincidencia', function () {
    $penalizacion = peRescindir(PE_CLIENTE, peSolicitud(1, '2026-12-20', '2026-12-30'));

    expect($penalizacion->peso)->toBe(0)
        ->and(app(ReincidenciaDeLaCuenta::class)->puntosFirmes(PE_CLIENTE))->toBe(0);
});

test('la vista previa muestra la consecuencia exacta de cada causa sin escribir nada', function () {
    $id = peSolicitud(24, '2026-12-12', '2026-12-30');

    $vista = app(ConsultarConsecuenciaDeRescision::class)->ejecutar(PE_CLIENTE, $id);

    expect($vista['parte'])->toBe('cliente')
        ->and($vista['consecuencias'])->toHaveKeys(['propia', 'fuerza_mayor', 'incumplimiento_contraparte'])
        ->and($vista['consecuencias']['propia']['tramo'])->toBe('cercana')
        ->and($vista['consecuencias']['propia']['peso'])->toBe(2)
        ->and($vista['consecuencias']['propia']['estado'])->toBe('firme')
        ->and($vista['consecuencias']['fuerza_mayor']['estado'])->toBe('provisional')
        ->and(Penalizacion::query()->count())->toBe(0);
});

test('si la consecuencia cambió entre la vista previa y la confirmación, rescindir responde consecuencia_cambio y no escribe', function () {
    $id = peSolicitud(24, '2026-12-12', '2026-12-30');
    $version = app(ConsultarConsecuenciaDeRescision::class)->ejecutar(PE_CLIENTE, $id)['consecuencias']['propia']['version_consecuencia'];

    // Pasa el tiempo: el trabajo ya está iniciado y el tramo sube a «iniciada».
    DB::table('sol_solicitudes_servicio')->where('id', $id)->update(['iniciada_en' => now(), 'iniciada_por' => 'cliente']);

    try {
        app(RescindirSolicitud::class)->ejecutar(PE_CLIENTE, $id, PE_MOTIVO, 'propia', $version);
        $this->fail('Debió rechazar por consecuencia_cambio.');
    } catch (EstadoNoPermiteAccion $excepcion) {
        expect($excepcion->codigo)->toBe('consecuencia_cambio')
            ->and($excepcion->detalle['tramo'])->toBe('iniciada');
    }

    expect(Penalizacion::query()->count())->toBe(0)
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('estado'))->toBe('adjudicada');
});

// --- Causas ---------------------------------------------------------------------------------------------------

test('fuerza mayor es provisional: cuenta en el promedio pero no en los puntos hasta que un administrador decide', function () {
    $promedios = app(CalificacionDeProveedores::class);
    $id = peSolicitud(24, '2026-12-12', '2026-12-30');

    $penalizacion = peRescindir(PE_TITULAR, $id, 'fuerza_mayor');

    expect($penalizacion->estado)->toBe('provisional')
        ->and($penalizacion->evidencia_hasta->toDateTimeString())->toBe(now()->addHours(72)->toDateTimeString())
        ->and($promedios->porProveedor[7]['promedio'])->toBe('1.00')
        ->and(app(ReincidenciaDeLaCuenta::class)->puntosFirmes(PE_TITULAR))->toBe(0);
});

test('solo quien rescindió sube evidencia y solo dentro de las 72 h', function () {
    $penalizacion = peRescindir(PE_TITULAR, peSolicitud(24, '2026-12-12', '2026-12-30'), 'incumplimiento_contraparte');

    expect(fn () => app(RegistrarEvidenciaDeRescision::class)->ejecutar(PE_CLIENTE, $penalizacion->solicitud_id, 'El cliente no abrió el acceso al lote.'))
        ->toThrow(CalificacionInvalida::class);

    app(RegistrarEvidenciaDeRescision::class)->ejecutar(PE_TITULAR, $penalizacion->solicitud_id, 'El cliente no abrió el acceso al lote.');
    expect($penalizacion->evidencias()->count())->toBe(1);

    Carbon::setTestNow(now()->addHours(73));
    expect(fn () => app(RegistrarEvidenciaDeRescision::class)->ejecutar(PE_TITULAR, $penalizacion->solicitud_id, 'Otra evidencia que llega tarde.'))
        ->toThrow(CalificacionInvalida::class);
});

test('el administrador exonera: la penalización deja de contar en el promedio y en los puntos', function () {
    $promedios = app(CalificacionDeProveedores::class);
    $penalizacion = peRescindir(PE_TITULAR, peSolicitud(24, '2026-12-12', '2026-12-30'), 'fuerza_mayor');

    app(ResolverPenalizacion::class)->ejecutar(PE_ADMIN, $penalizacion->id, ResolverPenalizacion::EXONERADA, 'Hubo una tormenta documentada ese día.');

    expect(Penalizacion::query()->vigentes()->count())->toBe(0)
        ->and($promedios->porProveedor[7]['conteo'])->toBe(0)
        ->and(DB::table('cal_penalizacion_resoluciones')->count())->toBe(1)
        ->and(DB::table('cal_penalizaciones')->where('id', $penalizacion->id)->value('estado'))->toBe('provisional');
});

test('el administrador confirma: la penalización queda firme y suma sus puntos', function () {
    $penalizacion = peRescindir(PE_TITULAR, peSolicitud(24, '2026-12-12', '2026-12-30'), 'fuerza_mayor');

    app(ResolverPenalizacion::class)->ejecutar(PE_ADMIN, $penalizacion->id, ResolverPenalizacion::CONFIRMADA, 'No presentó evidencia suficiente.');

    expect(app(ReincidenciaDeLaCuenta::class)->puntosFirmes(PE_TITULAR))->toBe(2);
});

test('si se prueba el incumplimiento de la contraparte, la penalización pasa a ella', function () {
    $penalizacion = peRescindir(PE_TITULAR, peSolicitud(24, '2026-12-12', '2026-12-30'), 'incumplimiento_contraparte');

    app(ResolverPenalizacion::class)->ejecutar(PE_ADMIN, $penalizacion->id, ResolverPenalizacion::TRASLADADA, 'El cliente nunca dio acceso, probado con fotos.');

    $trasladada = Penalizacion::query()->where('solicitud_id', $penalizacion->solicitud_id)->where('parte', 'cliente')->first();

    expect($trasladada)->not->toBeNull()
        ->and($trasladada->origen)->toBe('resolucion_admin')
        ->and($trasladada->estado)->toBe('firme')
        ->and($trasladada->cuenta_usuario_id)->toBe(PE_CLIENTE)
        ->and(app(ReincidenciaDeLaCuenta::class)->puntosFirmes(PE_TITULAR))->toBe(0)
        ->and(app(ReincidenciaDeLaCuenta::class)->puntosFirmes(PE_CLIENTE))->toBe($penalizacion->puntos);
});

test('una penalización ya resuelta no se resuelve dos veces y la decisión exige motivo', function () {
    $penalizacion = peRescindir(PE_TITULAR, peSolicitud(24, '2026-12-12', '2026-12-30'), 'fuerza_mayor');

    expect(fn () => app(ResolverPenalizacion::class)->ejecutar(PE_ADMIN, $penalizacion->id, ResolverPenalizacion::EXONERADA, 'corto'))->toThrow(CalificacionInvalida::class);

    app(ResolverPenalizacion::class)->ejecutar(PE_ADMIN, $penalizacion->id, ResolverPenalizacion::EXONERADA, 'Hubo una tormenta documentada.');

    expect(fn () => app(ResolverPenalizacion::class)->ejecutar(PE_ADMIN, $penalizacion->id, ResolverPenalizacion::CONFIRMADA, 'Cambio de opinión sin base.'))->toThrow(CalificacionInvalida::class);
});

// --- Marca de inicio ------------------------------------------------------------------------------------------

test('cualquiera de las dos partes marca «Trabajo iniciado» y el sistema nunca lo marca solo', function (int $usuario, string $parte) {
    $id = peSolicitud(24, '2026-12-09', '2026-12-09');

    // El rango ya pasó y nadie marcó: el sistema no inicia ni penaliza.
    app(VigilarPlazosDelTrabajo::class)->ejecutar();
    expect(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('estado'))->toBe('adjudicada');

    $solicitud = app(MarcarTrabajoIniciado::class)->ejecutar($usuario, $id);

    expect($solicitud->estado->value)->toBe('en_ejecucion')
        ->and($solicitud->iniciada_por)->toBe($parte)
        ->and($solicitud->iniciada_en)->not->toBeNull()
        ->and(Penalizacion::query()->count())->toBe(0);

    expect(fn () => app(MarcarTrabajoIniciado::class)->ejecutar($usuario, $id))->toThrow(EstadoNoPermiteAccion::class);
})->with([[PE_CLIENTE, 'cliente'], [PE_TITULAR, 'proveedor'], [PE_OPERADOR, 'proveedor']]);

test('pasado el fin del rango sin marca, avisa a las dos partes una sola vez y no penaliza', function () {
    peSolicitud(48, '2026-12-05', '2026-12-08');
    peSolicitud(48, '2026-12-05', '2026-12-20');

    expect(app(VigilarPlazosDelTrabajo::class)->ejecutar()['inicios_vencidos'])->toBe(1)
        ->and(app(VigilarPlazosDelTrabajo::class)->ejecutar()['inicios_vencidos'])->toBe(0)
        ->and(Penalizacion::query()->count())->toBe(0);

    Event::assertDispatched(AvisoDeCuenta::class, fn (AvisoDeCuenta $a): bool => $a->tipo === 'inicio_vencido' && count($a->usuarios) >= 2);
});

// --- Reprogramación ---------------------------------------------------------------------------------------------

test('la contraparte acepta la reprogramación y el rango cambia sin penalización', function () {
    $id = peSolicitud(24, '2026-12-12', '2026-12-20');

    app(ReprogramarInicio::class)->proponer(PE_CLIENTE, $id, '2026-12-25', '2026-12-30', 'La lluvia atrasó la siembra.');

    expect(fn () => app(ReprogramarInicio::class)->responder(PE_CLIENTE, $id, true))->toThrow(EstadoNoPermiteAccion::class);

    $solicitud = app(ReprogramarInicio::class)->responder(PE_OPERADOR, $id, true);

    expect($solicitud->inicio_desde->toDateString())->toBe('2026-12-25')
        ->and($solicitud->inicio_hasta->toDateString())->toBe('2026-12-30')
        ->and(Penalizacion::query()->count())->toBe(0);
});

test('rechazar o dejar vencer la reprogramación conserva el rango vigente', function () {
    $id = peSolicitud(24, '2026-12-12', '2026-12-20');
    app(ReprogramarInicio::class)->proponer(PE_TITULAR, $id, '2026-12-25', '2026-12-30', null);
    app(ReprogramarInicio::class)->responder(PE_CLIENTE, $id, false);

    expect(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('inicio_desde'))->toContain('2026-12-12');

    app(ReprogramarInicio::class)->proponer(PE_CLIENTE, $id, '2026-12-26', '2026-12-31', null);
    Carbon::setTestNow(now()->addHours(49));

    expect(app(VigilarPlazosDelTrabajo::class)->ejecutar()['propuestas_vencidas'])->toBe(1)
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('inicio_desde'))->toContain('2026-12-12');
    expect(fn () => app(ReprogramarInicio::class)->responder(PE_TITULAR, $id, true))->toThrow(EstadoNoPermiteAccion::class);
});

test('solo hay una propuesta de reprogramación pendiente a la vez', function () {
    $id = peSolicitud(24, '2026-12-12', '2026-12-20');
    app(ReprogramarInicio::class)->proponer(PE_CLIENTE, $id, '2026-12-25', '2026-12-30', null);

    expect(fn () => app(ReprogramarInicio::class)->proponer(PE_TITULAR, $id, '2026-12-26', '2026-12-31', null))->toThrow(EstadoNoPermiteAccion::class);
});

// --- Mutuo acuerdo ----------------------------------------------------------------------------------------------

test('el mutuo acuerdo confirmado cancela el trabajo sin penalización para nadie', function () {
    $id = peSolicitud(24, '2026-12-11', '2026-12-20');

    app(RescindirDeComunAcuerdo::class)->proponer(PE_CLIENTE, $id, 'Cambió el cultivo y ya no hace falta.');
    expect(fn () => app(RescindirDeComunAcuerdo::class)->responder(PE_CLIENTE, $id, true))->toThrow(EstadoNoPermiteAccion::class);

    $solicitud = app(RescindirDeComunAcuerdo::class)->responder(PE_TITULAR, $id, true);

    expect($solicitud->estado->value)->toBe('cancelada')
        ->and($solicitud->rescindida_por->value)->toBe('mutuo')
        ->and(Penalizacion::query()->count())->toBe(0);
});

test('rechazar o dejar vencer el mutuo acuerdo no cambia el trabajo', function () {
    $id = peSolicitud(24, '2026-12-11', '2026-12-20');
    app(RescindirDeComunAcuerdo::class)->proponer(PE_TITULAR, $id, 'Prefiero no hacer este trabajo.');
    app(RescindirDeComunAcuerdo::class)->responder(PE_CLIENTE, $id, false);

    app(RescindirDeComunAcuerdo::class)->proponer(PE_TITULAR, $id, 'Insisto en no hacer este trabajo.');
    Carbon::setTestNow(now()->addHours(49));
    app(VigilarPlazosDelTrabajo::class)->ejecutar();

    expect(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('estado'))->toBe('adjudicada')
        ->and(Penalizacion::query()->count())->toBe(0);
});

// --- Cumplimiento -------------------------------------------------------------------------------------------------

test('el cumplimiento aparece desde 5 trabajos y baja con las rescisiones firmes', function () {
    $cumplimiento = app(CalcularCumplimiento::class);

    for ($i = 0; $i < 4; $i++) {
        DB::table('sol_solicitudes_servicio')->where('id', peSolicitud(300, null, null, 'finalizada'))->update(['finalizada_en' => now()->subDays(10 + $i)]);
    }

    expect($cumplimiento->deProveedor(7)['porcentaje'])->toBeNull()
        ->and($cumplimiento->deProveedor(7)['nivel'])->toBe('nuevo');

    peRescindir(PE_TITULAR, peSolicitud(24, '2026-12-20', '2026-12-30'));

    $despues = $cumplimiento->deProveedor(7);

    expect($despues['trabajos'])->toBe(5)
        ->and($despues['porcentaje'])->toBe('80.00');
});

test('el cumplimiento del cliente también se calcula y una rescisión exonerada no cuenta', function () {
    $penalizacion = peRescindir(PE_CLIENTE, peSolicitud(24, '2026-12-20', '2026-12-30'), 'fuerza_mayor');
    app(ResolverPenalizacion::class)->ejecutar(PE_ADMIN, $penalizacion->id, ResolverPenalizacion::EXONERADA, 'Un bloqueo de caminos lo impidió.');

    expect(app(CalcularCumplimiento::class)->deCliente(1)['trabajos'])->toBe(0);
});

// --- Reincidencia ---------------------------------------------------------------------------------------------------

/** Suma `$cantidad` rescisiones firmes del titular 700 en tramo cercana (2 puntos cada una). */
function peReincidir(int $cantidad): void
{
    for ($i = 0; $i < $cantidad; $i++) {
        peRescindir(PE_TITULAR, peSolicitud(24, '2026-12-12', '2026-12-30'));
    }
}

test('de 1 a 5 puntos solo avisan; desde 3 marcan cumplimiento bajo y nada restringe', function () {
    peReincidir(1);
    expect(app(ReincidenciaDeLaCuenta::class)->nivel(PE_TITULAR)->value)->toBe('aviso')
        ->and(app(ReincidenciaDeLaCuenta::class)->tienePrioridadBaja(PE_TITULAR))->toBeFalse();

    peReincidir(1);
    expect(app(ReincidenciaDeLaCuenta::class)->puntosFirmes(PE_TITULAR))->toBe(4)
        ->and(app(ReincidenciaDeLaCuenta::class)->nivel(PE_TITULAR)->value)->toBe('aviso')
        ->and(app(ReincidenciaDeLaCuenta::class)->tienePrioridadBaja(PE_TITULAR))->toBeTrue()
        ->and(app(CalcularCumplimiento::class)->deProveedor(7, PE_TITULAR)['nivel'])->toBe('bajo')
        ->and(Restriccion::query()->count())->toBe(0);
});

test('de 6 a 8 puntos el sistema PROPONE una suspensión y no rige hasta que un administrador la confirma', function () {
    peReincidir(3);

    $restriccion = Restriccion::query()->firstOrFail();

    expect($restriccion->nivel)->toBe('suspension')
        ->and($restriccion->puntos)->toBe(6)
        ->and(app(ReincidenciaDeLaCuenta::class)->restriccionVigente(PE_TITULAR))->toBeNull();

    // Sigue pudiendo operar: la propuesta no es una suspensión.
    app(ReincidenciaDeLaCuenta::class)->exigirSinRestriccion(PE_TITULAR);

    app(ResolverRestriccion::class)->ejecutar(PE_ADMIN, $restriccion->id, 'confirmada', 'Reincidencia confirmada en el panel.');

    expect(app(ReincidenciaDeLaCuenta::class)->restriccionVigente(PE_TITULAR)['nivel'])->toBe('suspension')
        ->and(fn () => app(ReincidenciaDeLaCuenta::class)->exigirSinRestriccion(PE_TITULAR))->toThrow(CuentaRestringida::class);

    // Solo la cuenta que rescindió: la del cliente y la de otro proveedor siguen libres.
    app(ReincidenciaDeLaCuenta::class)->exigirSinRestriccion(PE_CLIENTE);
});

test('un administrador puede rechazar la propuesta o levantar una suspensión vigente', function () {
    peReincidir(3);
    $restriccion = Restriccion::query()->firstOrFail();

    app(ResolverRestriccion::class)->ejecutar(PE_ADMIN, $restriccion->id, 'rechazada', 'Fue un caso de fuerza mayor, se revisó.');
    expect(app(ReincidenciaDeLaCuenta::class)->restriccionVigente(PE_TITULAR))->toBeNull();

    peReincidir(1);
    $nueva = Restriccion::query()->orderByDesc('id')->firstOrFail();
    app(ResolverRestriccion::class)->ejecutar(PE_ADMIN, $nueva->id, 'confirmada', 'Reincidencia confirmada en el panel.');
    app(ResolverRestriccion::class)->ejecutar(PE_ADMIN, $nueva->id, 'levantada', 'La apelación procede: se levanta.');

    expect(app(ReincidenciaDeLaCuenta::class)->restriccionVigente(PE_TITULAR))->toBeNull();
});

test('con 9 puntos o más el sistema propone la revisión del administrador, con apelación de quien la recibe', function () {
    peReincidir(3);
    app(ResolverRestriccion::class)->ejecutar(PE_ADMIN, Restriccion::query()->firstOrFail()->id, 'rechazada', 'Se revisó la propuesta de suspensión y se descarta.');
    peReincidir(2);

    $restriccion = Restriccion::query()->orderByDesc('id')->firstOrFail();

    expect($restriccion->nivel)->toBe('revision');

    app(ResolverRestriccion::class)->ejecutar(PE_ADMIN, $restriccion->id, 'confirmada', 'Se revisó el caso y se confirma la restricción.');
    app(ResolverRestriccion::class)->apelar(PE_TITULAR, $restriccion->id, 'Fueron causas ajenas y puedo probarlo con fotos.');

    expect(DB::table('cal_restriccion_apelaciones')->count())->toBe(1)
        ->and(fn () => app(ResolverRestriccion::class)->apelar(PE_TITULAR, $restriccion->id, 'Una segunda apelación no procede.'))->toThrow(CalificacionInvalida::class)
        ->and(fn () => app(ResolverRestriccion::class)->apelar(PE_CLIENTE, $restriccion->id, 'Esta no es mi restricción ni mi cuenta.'))->toThrow(CalificacionInvalida::class);
});

test('los puntos fuera de los 90 días no cuentan', function () {
    $penalizacion = peRescindir(PE_TITULAR, peSolicitud(24, '2026-12-12', '2026-12-30'));
    DB::table('cal_penalizaciones')->where('id', $penalizacion->id)->update(['created_at' => now()->subDays(91)]);

    expect(app(ReincidenciaDeLaCuenta::class)->puntosFirmes(PE_TITULAR))->toBe(0);
});
