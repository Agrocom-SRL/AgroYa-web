<?php

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Negociacion\Aplicacion\ProcesarNegociacion;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Solicitudes\Aplicacion\CancelarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\CrearSolicitud;
use App\Dominios\Solicitudes\Aplicacion\EstimarSolicitudDelCliente;
use App\Dominios\Solicitudes\Aplicacion\ListarSolicitudesDelCliente;
use App\Dominios\Solicitudes\Aplicacion\ObtenerSolicitudDelCliente;
use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudCancelada;
use App\Dominios\Solicitudes\Contratos\ReputacionDeClientes;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\ClienteResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;
use Tests\TestCase;

/*
 * La API del cliente sobre sus solicitudes (especificación §10.1, ADR 0027 y 0030): crear es
 * idempotente por `uuid_cliente`, todo parte del cliente de la cuenta (un id ajeno es
 * 404, invariante 5 de CLAUDE.md), abrir exige precio propuesto y teléfono, y cancelar exige
 * motivo. Contra el ESQUEMA REAL (las migraciones, en SQLite en memoria) y los casos de
 * uso reales.
 */

uses(TestCase::class);

const USUARIO_ANA = 101;
const USUARIO_BETO = 102;

function clienteEsquema(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_terreno_fotos_table',
        'create_ntf_notificaciones_table',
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
}

/** Un cliente con su cuenta y un terreno de `$hectareas`. @return array{0: int, 1: int} cliente_id y terreno_id */
function clienteConTerreno(int $usuarioId, string $hectareas = '100.0000', bool $accesoDificil = false): array
{
    $clienteId = DB::table('sol_clientes')->insertGetId([
        'usuario_id' => $usuarioId,

        'nombre' => "Cliente {$usuarioId}",
        'telefono' => '70012345',
        'estado' => 'aprobado',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $terrenoId = DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId,
        'nombre' => "Terreno de {$usuarioId}",
        'hectareas' => $hectareas,
        'cultivo' => 'Soya',
        'acceso_dificil' => $accesoDificil,
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO,
        'provincia_codigo' => Ubicaciones::PROVINCIA,
        'municipio' => 'Warnes',
        // Dato antiguo de la columna en desuso: publicar no debe copiarlo.
        'comunidad' => 'Los Álamos',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$clienteId, $terrenoId];
}

/** @return array<string, mixed> */
function datosSolicitud(int $terrenoId, array $cambios = []): array
{
    return [
        'uuid_cliente' => (string) Str::uuid(),
        'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato 480 SL, 2 L/ha',
        'ventana_desde' => '2026-12-05',
        'ventana_hasta' => '2026-12-15',
        'precio_ha_propuesto' => '125',
        ...$cambios,
    ];
}

beforeEach(function () {
    // Sin base de cuentas: el bloqueo de fila se prueba en AccionesSobreCuentaTest.
    app()->instance(CuentasVigentes::class, new class implements CuentasVigentes
    {
        public function bloquear(array $usuarioIds): void {}
    });
    clienteEsquema();
    foreach (['neg_ofertas', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terreno_fotos', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }
    Carbon::setTestNow('2026-12-02 10:00:00');
    // Los oyentes de la negociación (avisos a operadores) tienen su propia prueba.
    Event::fake([SolicitudAbierta::class, SolicitudCancelada::class]);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('crear una solicitud la deja en borrador con el precio propuesto, su primer paso de historial y sin monto', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);

    [$solicitud, $creada] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));

    expect($creada)->toBeTrue()
        ->and($solicitud->estado)->toBe(EstadoSolicitud::Borrador)
        ->and($solicitud->hectareas_solicitadas)->toBe('80.0000')
        ->and($solicitud->cultivo)->toBe('Soya')
        ->and((string) $solicitud->precio_ha_propuesto)->toBe('125.0000')
        ->and($solicitud->monto_estimado)->toBeNull()
        ->and(DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $solicitud->id)->count())->toBe(1);
});

test('reintentar con el mismo uuid_cliente devuelve la misma solicitud y no crea otra (invariante 1)', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    $datos = datosSolicitud($terreno);

    [$primera] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, $datos);
    [$segunda, $creada] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, $datos);

    expect($creada)->toBeFalse()
        ->and($segunda->id)->toBe($primera->id)
        ->and(DB::table('sol_solicitudes_servicio')->count())->toBe(1)
        ->and(DB::table('sol_solicitud_cambios_estado')->count())->toBe(1);
});

test('el uuid_cliente de otro cliente no se reutiliza ni revela esa solicitud', function () {
    [, $terrenoAna] = clienteConTerreno(USUARIO_ANA);
    [, $terrenoBeto] = clienteConTerreno(USUARIO_BETO);
    $datos = datosSolicitud($terrenoAna);
    app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, $datos);

    expect(fn () => app(CrearSolicitud::class)->ejecutar(USUARIO_BETO, [...$datos, 'terreno_id' => $terrenoBeto]))
        ->toThrow(SolicitudInvalida::class);
    expect(DB::table('sol_solicitudes_servicio')->count())->toBe(1);
});

test('no se pide servicio sobre el terreno de otro cliente: responde como si no existiera', function () {
    clienteConTerreno(USUARIO_ANA);
    [, $terrenoBeto] = clienteConTerreno(USUARIO_BETO);

    try {
        app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terrenoBeto));
        $this->fail('Debió rechazar el terreno ajeno.');
    } catch (SolicitudInvalida $excepcion) {
        expect($excepcion->esAjeno)->toBeTrue();
    }

    expect(DB::table('sol_solicitudes_servicio')->count())->toBe(0);
});

test('las hectáreas no pueden superar las del terreno, comparadas en decimal exacto', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA, '100.0000');

    expect(fn () => app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno, ['hectareas_solicitadas' => '100.0001'])))
        ->toThrow(SolicitudInvalida::class);

    [$justa] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno, ['hectareas_solicitadas' => '100']));

    expect($justa->hectareas_solicitadas)->toBe('100.0000');
});

test('la fecha deseada no puede estar vencida', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);

    expect(fn () => app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno, ['ventana_desde' => '2026-11-01', 'ventana_hasta' => '2026-11-10'])))
        ->toThrow(SolicitudInvalida::class);
});

test('un cliente suspendido no pide servicios', function () {
    [$cliente, $terreno] = clienteConTerreno(USUARIO_ANA);
    DB::table('sol_clientes')->where('id', $cliente)->update(['estado' => 'suspendido']);

    expect(fn () => app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno)))->toThrow(SolicitudInvalida::class);
});

test('un administrador cancela con su nombre como origen', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));

    $cancelada = app(CancelarSolicitud::class)->porAdministrador(7, $solicitud->id, 'Error de datos reconocido por soporte');

    expect($cancelada->cancelada_por->value)->toBe('administrador')
        ->and(DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $solicitud->id)->orderByDesc('id')->value('actor_usuario_id'))->toBe(7);
});

test('el cliente nunca alcanza la solicitud de otro: ver, estimar, publicar y cancelar responden como si no existiera', function () {
    [, $terrenoAna] = clienteConTerreno(USUARIO_ANA);
    clienteConTerreno(USUARIO_BETO);
    [$deAna] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terrenoAna));

    $intentos = [
        fn () => app(ObtenerSolicitudDelCliente::class)->ejecutar(USUARIO_BETO, $deAna->id),
        fn () => app(EstimarSolicitudDelCliente::class)->ejecutar(USUARIO_BETO, $deAna->id),
        fn () => app(PublicarSolicitud::class)->ejecutar(USUARIO_BETO, $deAna->id),
        fn () => app(CancelarSolicitud::class)->porCliente(USUARIO_BETO, $deAna->id, 'Nada'),
    ];

    foreach ($intentos as $intento) {
        try {
            $intento();
            $this->fail('Debió responder como si la solicitud no existiera.');
        } catch (SolicitudInvalida $excepcion) {
            expect($excepcion->esAjeno)->toBeTrue();
        }
    }

    expect($deAna->fresh()->estado)->toBe(EstadoSolicitud::Borrador);
});

test('el listado es solo del cliente y separa lo activo del historial', function () {
    [, $terrenoAna] = clienteConTerreno(USUARIO_ANA);
    [, $terrenoBeto] = clienteConTerreno(USUARIO_BETO);
    [$viva] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terrenoAna));
    [$cancelada] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terrenoAna));
    app(CancelarSolicitud::class)->porCliente(USUARIO_ANA, $cancelada->id, 'Ya no hace falta');
    app(CrearSolicitud::class)->ejecutar(USUARIO_BETO, datosSolicitud($terrenoBeto));

    $listar = app(ListarSolicitudesDelCliente::class);

    expect($listar->ejecutar(USUARIO_ANA)->total())->toBe(2)
        ->and($listar->ejecutar(USUARIO_ANA, 'activas')->pluck('id')->all())->toBe([$viva->id])
        ->and($listar->ejecutar(USUARIO_ANA, 'historial')->pluck('id')->all())->toBe([$cancelada->id])
        ->and($listar->ejecutar(USUARIO_ANA, null, EstadoSolicitud::Borrador)->pluck('id')->all())->toBe([$viva->id]);
});

test('abrir congela el monto estimado con el precio propuesto, no fija vigencia y anuncia el hecho', function () {
    Event::fake([SolicitudAbierta::class, SolicitudCancelada::class]);
    [, $terreno] = clienteConTerreno(USUARIO_ANA, '100');
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));

    $abierta = app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id);

    // 80 ha × 125,00 = 10.000,00; sin recargos: el precio lo pone la negociación.
    expect($abierta->estado)->toBe(EstadoSolicitud::Abierta)
        ->and($abierta->monto_estimado)->toBe('10000.00')
        ->and($abierta->publicada_en)->not->toBeNull()
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $solicitud->id)->value('vence_en'))->toBeNull();
    Event::assertDispatched(SolicitudAbierta::class, fn (SolicitudAbierta $e): bool => $e->solicitudId === $solicitud->id);
});

/** Un cliente con promedio 1,5 en 12 calificaciones y avisado hace 40 días. @return array{0: int, 1: int} */
function clienteConPromedioBajo(): array
{
    [$cliente, $terreno] = clienteConTerreno(USUARIO_ANA, '100');
    DB::table('sol_clientes')->where('id', $cliente)->update([
        'calificacion_promedio' => '1.50', 'calificaciones_conteo' => 12, 'aviso_calificacion_en' => now()->subDays(40),
    ]);

    return [$cliente, $terreno];
}

test('un cliente con promedio bajo publica como cualquiera, aunque pasen 40 días desde el aviso (ADR 0113)', function () {
    [$cliente, $terreno] = clienteConPromedioBajo();

    app(ReputacionDeClientes::class)->actualizar($cliente, '1.50', 12);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));

    expect(DB::table('sol_clientes')->where('id', $cliente)->value('publicacion_limitada_en'))->toBeNull()
        ->and(app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id)->estado)->toBe(EstadoSolicitud::Abierta);
});

test('publicacion_limitada viaja siempre en falso en la API, aun con un dato viejo guardado (ADR 0113)', function () {
    [$cliente] = clienteConPromedioBajo();
    DB::table('sol_clientes')->where('id', $cliente)->update(['publicacion_limitada_en' => now()]);

    $cuerpo = (new ClienteResource(Cliente::query()->findOrFail($cliente)))->resolve(request());

    expect($cuerpo['publicacion_limitada'])->toBeFalse();
});

test('la migración libera al cliente limitado y conserva las restricciones que confirmó un administrador (ADR 0113)', function () {
    [$cliente] = clienteConPromedioBajo();
    DB::table('sol_clientes')->where('id', $cliente)->update(['publicacion_limitada_en' => now()]);
    DB::table('cal_restriccion_resoluciones')->delete();
    DB::table('cal_restricciones')->delete();
    $restriccion = DB::table('cal_restricciones')->insertGetId([
        'sujeto_tipo' => 'cliente', 'cuenta_usuario_id' => USUARIO_ANA, 'solicitud_id' => 1, 'nivel' => 'suspension', 'puntos' => 6,
        'motivo' => 'Suma 6 puntos en 90 días.', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('cal_restriccion_resoluciones')->insert([
        'restriccion_id' => $restriccion, 'decision' => 'confirmada', 'desde' => now(), 'hasta' => now()->addDays(14),
        'motivo' => 'Confirmada en el panel.', 'autor_usuario_id' => 50, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $migracion = require database_path('migrations/2027_02_23_100000_libera_los_clientes_limitados_por_calificacion.php');

    $migracion->up();
    $migracion->down();

    expect(DB::table('sol_clientes')->where('id', $cliente)->value('publicacion_limitada_en'))->toBeNull()
        ->and(app(RestriccionesDeCuenta::class)->restriccionVigente(USUARIO_ANA)['restriccion_id'] ?? null)->toBe($restriccion);
});

test('abrir exige precio propuesto y teléfono en la cuenta', function () {
    [$cliente, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$sinPrecio] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno, ['precio_ha_propuesto' => null]));

    expect(fn () => app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $sinPrecio->id))->toThrow(SolicitudInvalida::class);

    [$conPrecio] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));
    DB::table('sol_clientes')->where('id', $cliente)->update(['telefono' => null]);

    expect(fn () => app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $conPrecio->id))->toThrow(SolicitudInvalida::class);
});

test('abrir copia a la solicitud el departamento, la provincia y el municipio del terreno (la comunidad ya no se copia), y no cambian si el terreno se corrige después', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));

    expect($solicitud->departamento_codigo)->toBeNull()->and($solicitud->provincia_codigo)->toBeNull();

    $abierta = app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id);

    expect($abierta->departamento_codigo)->toBe('07')
        ->and($abierta->provincia_codigo)->toBe('0702')
        ->and($abierta->municipio)->toBe('Warnes')
        ->and($abierta->comunidad)->toBeNull();

    DB::table('sol_terrenos')->where('id', $terreno)->update(['departamento_codigo' => '03', 'provincia_codigo' => '0301', 'municipio' => 'Otro']);

    $releida = app(ObtenerSolicitudDelCliente::class)->ejecutar(USUARIO_ANA, $solicitud->id);
    expect($releida->departamento_codigo)->toBe('07')->and($releida->provincia_codigo)->toBe('0702')->and($releida->municipio)->toBe('Warnes');
});

test('abrir exige departamento y provincia en el terreno y que la provincia sea del departamento', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));
    $campoRechazado = function () use ($solicitud): ?string {
        try {
            app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id);
        } catch (SolicitudInvalida $e) {
            return $e->campo;
        }

        return null;
    };

    DB::table('sol_terrenos')->where('id', $terreno)->update(['departamento_codigo' => null, 'provincia_codigo' => null]);
    expect($campoRechazado())->toBe('departamento_codigo');

    DB::table('sol_terrenos')->where('id', $terreno)->update(['departamento_codigo' => '07', 'provincia_codigo' => null]);
    expect($campoRechazado())->toBe('provincia_codigo');

    // Cercado (0301) es de Cochabamba, no de Santa Cruz.
    DB::table('sol_terrenos')->where('id', $terreno)->update(['departamento_codigo' => '07', 'provincia_codigo' => '0301']);
    expect($campoRechazado())->toBe('provincia_codigo');

    // Un departamento que ya no está en el catálogo tampoco pasa.
    DB::table('sol_terrenos')->where('id', $terreno)->update(['departamento_codigo' => '99', 'provincia_codigo' => '9901']);
    expect($campoRechazado())->toBe('provincia_codigo');

    expect(DB::table('sol_solicitudes_servicio')->where('id', $solicitud->id)->value('estado'))->toBe('borrador');

    DB::table('sol_terrenos')->where('id', $terreno)->update(['departamento_codigo' => '03', 'provincia_codigo' => '0301']);
    expect($campoRechazado())->toBeNull()
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $solicitud->id)->value('departamento_codigo'))->toBe('03');
});

test('la estimación es el monto con el precio propuesto', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));

    $estimacion = app(EstimarSolicitudDelCliente::class)->ejecutar(USUARIO_ANA, $solicitud->id);

    expect($estimacion['precio_acordado'])->toBeFalse()
        ->and($estimacion['monto_estimado'])->toBe('10000.00');
});

test('una abierta no se vuelve a abrir', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));
    app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id);

    expect(fn () => app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id))
        ->toThrow(TransicionSolicitudNoPermitida::class);
});

test('la solicitud no expira: meses después sigue abierta, con su precio propuesto, hasta que el cliente la cancela', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));
    app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id);

    Carbon::setTestNow(Carbon::now()->addDays(200));
    app(ProcesarNegociacion::class)->ejecutar();

    $despues = $solicitud->fresh();
    expect($despues->estado)->toBe(EstadoSolicitud::Abierta)
        ->and((string) $despues->precio_ha_propuesto)->toBe('125.0000');

    app(CancelarSolicitud::class)->porCliente(USUARIO_ANA, $solicitud->id, 'Ya no la necesito');

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Cancelada);
});

test('la fecha deseada es opcional: se crea y se abre sin ventana', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno, ['ventana_desde' => null, 'ventana_hasta' => null]));

    $abierta = app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id);

    expect($abierta->estado)->toBe(EstadoSolicitud::Abierta)
        ->and($abierta->ventana_desde)->toBeNull()
        ->and($abierta->ventana_hasta)->toBeNull();
});

test('la fecha deseada no puede estar en el pasado ni más allá de la anticipación máxima', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    $maximo = (int) config('negociacion.anticipacion_maxima_dias');
    $lejana = Carbon::today()->addDays($maximo + 1)->toDateString();
    $limite = Carbon::today()->addDays($maximo)->toDateString();

    expect(fn () => app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno, ['ventana_desde' => $lejana, 'ventana_hasta' => $lejana])))
        ->toThrow(SolicitudInvalida::class);

    [$enElLimite] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno, ['ventana_desde' => $limite, 'ventana_hasta' => $limite]));

    expect($enElLimite->ventana_hasta->toDateString())->toBe($limite);
});

test('cancelar exige motivo, guarda quién y por qué, y anuncia el hecho', function () {
    Event::fake([SolicitudAbierta::class, SolicitudCancelada::class]);
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));
    app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id);

    expect(fn () => app(CancelarSolicitud::class)->porCliente(USUARIO_ANA, $solicitud->id, '   '))->toThrow(SolicitudInvalida::class);

    $cancelada = app(CancelarSolicitud::class)->porCliente(USUARIO_ANA, $solicitud->id, 'Cambió la fecha de siembra');

    expect($cancelada->estado)->toBe(EstadoSolicitud::Cancelada)
        ->and($cancelada->cancelada_por->value)->toBe('cliente')
        ->and($cancelada->motivo_cancelacion)->toBe('Cambió la fecha de siembra');
    Event::assertDispatched(SolicitudCancelada::class, fn (SolicitudCancelada $e): bool => $e->estadoPrevio === 'abierta' && $e->canceladaPor === 'cliente');
});

test('una solicitud adjudicada o en ejecución no se cancela por el camino del cliente: se rescinde', function (string $estado) {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud->id)->update(['estado' => $estado]);

    expect(fn () => app(CancelarSolicitud::class)->porCliente(USUARIO_ANA, $solicitud->id, 'Ya no la quiero'))
        ->toThrow(EstadoNoPermiteAccion::class);
})->with(['adjudicada', 'en_ejecucion']);

test('el detalle trae el historial de cada cambio de estado en orden', function () {
    [, $terreno] = clienteConTerreno(USUARIO_ANA);
    [$solicitud] = app(CrearSolicitud::class)->ejecutar(USUARIO_ANA, datosSolicitud($terreno));
    app(PublicarSolicitud::class)->ejecutar(USUARIO_ANA, $solicitud->id);
    app(CancelarSolicitud::class)->porCliente(USUARIO_ANA, $solicitud->id, 'Cambio de planes');

    $detalle = app(ObtenerSolicitudDelCliente::class)->ejecutar(USUARIO_ANA, $solicitud->id);

    expect($detalle->historial->map(fn ($paso): string => ($paso->estado_anterior?->value ?? 'nada').'>'.$paso->estado_nuevo->value)->all())
        ->toBe(['nada>borrador', 'borrador>abierta', 'abierta>cancelada']);
});
