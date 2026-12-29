<?php

use App\Dominios\Flota\Contratos\DatosDron;
use App\Dominios\Flota\Contratos\DatosEquipoApto;
use App\Dominios\Flota\Contratos\DatosIntegrantesEquipo;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Aplicacion\Mensajeria;
use App\Dominios\Negociacion\Aplicacion\Negociar;
use App\Dominios\Negociacion\Aplicacion\Presentacion;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Negociacion\Infraestructura\Broadcast\MensajeNuevo;
use App\Dominios\Negociacion\Infraestructura\Broadcast\SolicitudCambio;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarCambioDePrecio;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarFinalizacion;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarNuevaSolicitud;
use App\Dominios\Negociacion\Infraestructura\Oyentes\CerrarNegociacionPorCancelacion;
use App\Dominios\Negociacion\Infraestructura\Oyentes\CerrarNegociacionPorRescision;
use App\Dominios\Negociacion\Infraestructura\Oyentes\DifundirEnVivo;
use App\Dominios\Notificaciones\Aplicacion\DispositivosPush;
use App\Dominios\Notificaciones\Infraestructura\EntregarNotificacionDelEvento;
use App\Dominios\Notificaciones\Infraestructura\Jobs\EnviarPushDeAviso;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Aplicacion\CrearSolicitud;
use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\PrecioPropuestoCambiado;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudCancelada;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizada;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Soporte\CuentasFalsas;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\Soporte\Ubicaciones;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Eventos en vivo (broadcasting): `solicitud.cambio` y `mensaje.nuevo`. El socket solo avisa; la carga es cerrada.
 */

const EVO_CLIENTE = 900;
const EVO_TITULAR_7 = 701;
const EVO_TITULAR_8 = 702;
const EVO_OPERADOR_7 = 711;
const EVO_OTRO_CLIENTE = 901;

const EVO_CLAVES = ['solicitud_id', 'estado', 'rescindida', 'tipo', 'ocurrido_en'];

function evoMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_solicitud_cambios_estado_table',
        'create_sol_cliente_cambios_estado_table',
        'create_flo_drones_table', 'create_flo_equipos_table',
        'create_prv_proveedores_table',
        'crea_sec_contactos_referencia',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_cancelaciones_table',
        'create_cal_penalizaciones_table',
        'create_neg_mensajes_table',
        'create_neg_preferencias_table',
        'create_flo_dron_fotos_table',
        'create_sol_terreno_fotos_table',
        'create_ntf_notificaciones_table',
        ...Esquema::PENALIZACIONES,
    ]);
    Ubicaciones::sembrar();

    foreach (['sol_cliente_cambios_estado', 'sol_terreno_fotos', 'neg_preferencias', 'neg_mensajes', 'neg_cancelaciones', 'neg_ofertas', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    Event::fake([AvisoDeNegociacion::class, SolicitudAbierta::class, SolicitudCancelada::class, PrecioPropuestoCambiado::class, SolicitudCambio::class, MensajeNuevo::class]);
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));

    foreach ([1 => [EVO_CLIENTE, 'Cliente Ana', '70011122'], 2 => [EVO_OTRO_CLIENTE, 'Cliente Beto', '70033344']] as $id => [$usuario, $nombre, $telefono]) {
        DB::table('sol_clientes')->insert(['id' => $id, 'usuario_id' => $usuario, 'nombre' => $nombre, 'telefono' => $telefono, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    }

    DB::table('sol_terrenos')->insert([
        'id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote Norte', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA,
        'geometria' => json_encode(['type' => 'Polygon', 'coordinates' => [[[-60.8, -17.8], [-60.7, -17.8], [-60.7, -17.9], [-60.8, -17.9], [-60.8, -17.8]]]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // Sin base de cuentas: el bloqueo de fila se prueba en AccionesSobreCuentaTest.
    app()->instance(CuentasVigentes::class, new class implements CuentasVigentes
    {
        public function bloquear(array $usuarioIds): void {}
    });
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, EVO_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado', calificacionPromedio: '4.60', calificacionesConteo: 12),
            8 => new DatosProveedor(8, EVO_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, EVO_OPERADOR_7, 'Operador Siete', 'aprobado')],
    ));

    // Las cuentas: ninguna comparte persona con otra, salvo que una prueba lo pida (autocontratación).
    app()->instance(LecturaCuentas::class, new CuentasFalsas);

    app()->instance(LecturaEquipos::class, new class implements LecturaEquipos
    {
        public function aptosDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
        {
            return [new DatosEquipoApto($proveedorId * 10, $proveedorId, $proveedorId * 10 + 1, $proveedorId * 100, '40.00')];
        }

        public function equiposDeCuenta(int $usuarioId, bool $soloVigentes = true, ?DateTimeImmutable $hoy = null): array
        {
            return $usuarioId === EVO_OPERADOR_7 ? [70] : [];
        }

        public function tieneEquipoApto(int $proveedorId, ?DateTimeImmutable $hoy = null): bool
        {
            return true;
        }

        public function vigentesDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }
    });

    app()->instance(LecturaIntegrantesDeEquipo::class, new class implements LecturaIntegrantesDeEquipo
    {
        public function integrantes(int $equipoId): ?DatosIntegrantesEquipo
        {
            return new DatosIntegrantesEquipo($equipoId, intdiv($equipoId, 10), $equipoId + 1, intdiv($equipoId, 10) * 100, 'externo');
        }
    });

    app()->instance(FotosDePerfil::class, new class implements FotosDePerfil
    {
        public function urlDe(int $usuarioId): ?string
        {
            return $usuarioId === EVO_OPERADOR_7 ? "/api/personas/{$usuarioId}/foto?firma=prueba" : null;
        }
    });

    app()->instance(LecturaDrones::class, new class implements LecturaDrones
    {
        public function dron(int $id): ?DatosDron
        {
            return new DatosDron($id, intdiv($id, 100), intdiv($id, 100), 'DJI', 'Agras T40', 'aprobado', '40.00');
        }

        public function fotosAprobadas(int $dronId): array
        {
            return [['id' => 1]];
        }

        public function tieneDron(int $proveedorId): bool
        {
            return true;
        }

        public function tieneDronConFotosSubidas(int $proveedorId): bool
        {
            return true;
        }

        public function tieneDronAprobado(int $proveedorId): bool
        {
            return true;
        }
    });
}

/** Crea y abre una solicitud del cliente 1 sobre el terreno 1 (80 ha a 125 por hectárea). */
function evoAbierta(string $precio = '125', string $hectareas = '80', int $usuario = EVO_CLIENTE, int $terreno = 1, bool $conFecha = true): int
{
    [$solicitud] = app(CrearSolicitud::class)->ejecutar($usuario, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => $hectareas,
        'producto_indicado' => 'Glifosato', 'precio_ha_propuesto' => $precio,
        ...($conFecha ? ['ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20'] : []),
    ]);

    return app(PublicarSolicitud::class)->ejecutar($usuario, $solicitud->id)->id;
}

function evoEstado(int $solicitudId): string
{
    return (string) DB::table('sol_solicitudes_servicio')->where('id', $solicitudId)->value('estado');
}

function evoOfertar(int $usuario, int $solicitudId, string $tipo = 'acepta_propuesta', ?string $precio = null, ?string $uuid = null): Oferta
{
    return app(Negociar::class)->ofertar($usuario, $solicitudId, ['uuid_cliente' => $uuid ?? (string) Str::uuid(), 'tipo' => $tipo, 'precio_ha' => $precio])[0];
}

/** Los avisos que salieron de un tipo: lista de [claveEvento, usuarios]. */
function evoAvisos(string $tipo): array
{
    return Event::dispatched(AvisoDeNegociacion::class)
        ->map(fn (array $llamada): AvisoDeNegociacion => $llamada[0])
        ->filter(fn (AvisoDeNegociacion $e): bool => $e->tipo === $tipo)
        ->map(fn (AvisoDeNegociacion $e): array => [$e->claveEvento, $e->usuarios])
        ->values()
        ->all();
}

/** Los `SolicitudCambio` emitidos de un tipo. @return list<SolicitudCambio> */
function evoCambios(?string $tipo = null): array
{
    return Event::dispatched(SolicitudCambio::class)
        ->map(fn (array $llamada): SolicitudCambio => $llamada[0])
        ->filter(fn (SolicitudCambio $e): bool => $tipo === null || $e->tipo === $tipo)
        ->values()
        ->all();
}

/** @return list<string> */
function evoCanales(SolicitudCambio|MensajeNuevo $evento): array
{
    return array_map(fn ($canal): string => $canal->name, $evento->broadcastOn());
}

function evoAdjudicada(): array
{
    $solicitud = evoAbierta();
    $oferta = evoOfertar(EVO_TITULAR_7, $solicitud);
    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, EVO_CLIENTE, $oferta->id);

    return [$solicitud, $oferta];
}

test('ofertar emite solicitud.cambio a la solicitud y al usuario del cliente con la carga cerrada', function () {
    evoMundo();
    $solicitud = evoAbierta();
    evoOfertar(EVO_TITULAR_7, $solicitud);

    $cambios = evoCambios('oferta_recibida');
    expect($cambios)->not->toBeEmpty();
    $evento = $cambios[0];
    expect($evento->broadcastAs())->toBe('solicitud.cambio')
        ->and(evoCanales($evento))->toContain('private-solicitud.'.$solicitud, 'private-usuario.'.EVO_CLIENTE)
        ->and(array_keys($evento->broadcastWith()))->toBe(EVO_CLAVES)
        ->and($evento->broadcastWith()['solicitud_id'])->toBe($solicitud)
        ->and($evento->broadcastWith()['rescindida'])->toBeFalse()
        ->and($evento->broadcastWith()['ocurrido_en'])->toEndWith('+00:00');
});

test('contraoferta, rechazo y retiro emiten a la contraparte', function () {
    evoMundo();
    $solicitud = evoAbierta();
    $de7 = evoOfertar(EVO_TITULAR_7, $solicitud, 'contraoferta', '118');
    app(Negociar::class)->rechazar(Negociar::LADO_CLIENTE, EVO_CLIENTE, $de7->id);
    $otra = evoOfertar(EVO_TITULAR_8, $solicitud);
    app(Negociar::class)->retirar(Negociar::LADO_PROVEEDOR, EVO_TITULAR_8, $otra->id);

    expect(evoCanales(evoCambios('oferta_rechazada')[0]))->toContain('private-usuario.'.EVO_TITULAR_7)->not->toContain('private-usuario.'.EVO_TITULAR_8)
        ->and(evoCanales(evoCambios('oferta_retirada_por_autor')[0]))->toContain('private-usuario.'.EVO_CLIENTE);
});

test('adjudicar emite a cliente, ganador y perdedores con el estado adjudicada', function () {
    evoMundo();
    $solicitud = evoAbierta();
    $de7 = evoOfertar(EVO_TITULAR_7, $solicitud, 'contraoferta', '118');
    evoOfertar(EVO_TITULAR_8, $solicitud);
    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, EVO_CLIENTE, $de7->id);

    $adjudicada = evoCambios('solicitud_adjudicada')[0];
    expect($adjudicada->broadcastWith()['estado'])->toBe('adjudicada')
        ->and(evoCanales($adjudicada))->toContain('private-usuario.'.EVO_CLIENTE, 'private-usuario.'.EVO_TITULAR_7)
        ->and(evoCanales(evoCambios('oferta_no_adjudicada')[0]))->toContain('private-usuario.'.EVO_TITULAR_8);
});

test('cancelar, finalizar y rescindir emiten solicitud.cambio', function () {
    evoMundo();
    $solicitud = evoAbierta();
    app(CerrarNegociacionPorCancelacion::class)->handle(new SolicitudCancelada($solicitud, 1, null, 'con_ofertas', 'administrador', 'Reclamo'));
    app(AvisarFinalizacion::class)->handle(new SolicitudFinalizada($solicitud, EVO_CLIENTE, 7, '10000.00', 'proveedor'));
    app(CerrarNegociacionPorRescision::class)->handle(new SolicitudRescindida($solicitud, 1, EVO_CLIENTE, 7, 'adjudicada', 'cliente', 'No cumplió lo acordado con el lote'));

    expect(evoCambios('solicitud_cancelada'))->toHaveCount(1)
        ->and(evoCanales(evoCambios('solicitud_finalizada')[0]))->toContain('private-solicitud.'.$solicitud, 'private-usuario.'.EVO_CLIENTE, 'private-usuario.'.EVO_TITULAR_7)
        ->and(evoCanales(evoCambios('solicitud_rescindida')[0]))->toContain('private-usuario.'.EVO_TITULAR_7, 'private-usuario.'.EVO_CLIENTE);
    foreach (evoCambios() as $evento) {
        expect(array_keys($evento->broadcastWith()))->toBe(EVO_CLAVES);
    }
});

test('una oferta deja el aviso en la bandeja del cliente y emite el evento en vivo; el push lo decide su categoría (ADR 0099 §C)', function () {
    evoMundo();
    $solicitud = evoAbierta();
    evoOfertar(EVO_TITULAR_7, $solicitud);

    expect(evoUsuarios('oferta_recibida'))->toContain(EVO_CLIENTE)
        ->and(evoCanales(evoCambios('oferta_recibida')[0]))->toContain('private-usuario.'.EVO_CLIENTE);
});

test('el mensaje de chat va solo a su conversación, trae el recurso completo y el otro proveedor no figura', function () {
    evoMundo();
    [$solicitud] = evoAdjudicada();
    [$mensaje] = app(Mensajeria::class)->enviar(EVO_CLIENTE, $solicitud, (string) Str::uuid(), 'Hola, ¿cuándo llegan?');

    $nuevos = Event::dispatched(MensajeNuevo::class)->map(fn (array $l): MensajeNuevo => $l[0])->filter(fn (MensajeNuevo $e): bool => $e->mensaje['tipo'] === 'texto')->values();
    expect($nuevos)->toHaveCount(1);
    $evento = $nuevos[0];
    expect($evento->broadcastAs())->toBe('mensaje.nuevo')
        ->and(evoCanales($evento))->toBe(["private-conversacion.{$solicitud}.7"])
        ->and(array_keys($evento->broadcastWith()))->toBe(['solicitud_id', 'mensaje'])
        ->and($evento->broadcastWith()['mensaje'])->toBe(Presentacion::mensaje($mensaje, 0));

    $aviso = collect(evoCambios('mensaje_nuevo'));
    expect($aviso)->toHaveCount(1)
        ->and(evoCanales($aviso[0]))->toBe(['private-usuario.'.EVO_TITULAR_7, 'private-usuario.'.EVO_OPERADOR_7, 'private-usuario.'.EVO_CLIENTE])
        ->and(json_encode($aviso[0]->broadcastWith()))->not->toContain('cuándo');

    foreach (Event::dispatched(MensajeNuevo::class) as [$e]) {
        expect(evoCanales($e))->not->toContain('private-solicitud.'.$solicitud)->not->toContain('private-usuario.'.EVO_TITULAR_8);
    }
});

test('un fallo del broadcaster no rompe el caso de uso', function () {
    evoMundo();
    Event::swap(new class(app('events')) extends Dispatcher
    {
        public function __construct(private $real) {}

        public function dispatch($event, $payload = [], $halt = false)
        {
            if ($event instanceof SolicitudCambio) {
                throw new RuntimeException('Reverb caído');
            }

            return $this->real->dispatch($event, $payload, $halt);
        }
    });
    $oyente = app(DifundirEnVivo::class);

    $oyente->alCambiarLaSolicitud(new EstadoDeSolicitudCambio(1, 'oferta_recibida', 'abierta', false, [1], '2026-12-10T09:00:00+00:00'));

    expect(true)->toBeTrue();
});

/** Usuarios (ordenados) que reciben el `solicitud.cambio` de un tipo, por sus canales `usuario.{id}`. @return list<int> */
function evoUsuarios(string $tipo, int $indice = 0): array
{
    $usuarios = collect(evoCambios($tipo)[$indice] ?? null ? evoCanales(evoCambios($tipo)[$indice]) : [])
        ->filter(fn (string $canal): bool => str_starts_with($canal, 'private-usuario.'))
        ->map(fn (string $canal): int => (int) substr($canal, strlen('private-usuario.')))
        ->unique()->sort()->values()->all();

    return $usuarios;
}

test('publicar avisa al cliente (sus otras pantallas) y a los proveedores que cumplen', function () {
    evoMundo();
    $solicitud = evoAbierta();
    app(AvisarNuevaSolicitud::class)->handle(new SolicitudAbierta($solicitud, 1, EVO_CLIENTE, '80', '125', 'herbicida', Ubicaciones::DEPARTAMENTO));

    expect(evoUsuarios('nueva_solicitud_abierta'))->toContain(EVO_CLIENTE, EVO_TITULAR_7);
});

test('publicar sin ningun proveedor elegible igual sincroniza al cliente', function () {
    evoMundo();
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([], []));
    $solicitud = evoAbierta();
    app(AvisarNuevaSolicitud::class)->handle(new SolicitudAbierta($solicitud, 1, EVO_CLIENTE, '80', '125', 'herbicida', Ubicaciones::DEPARTAMENTO));

    expect(evoUsuarios('nueva_solicitud_abierta'))->toBe([EVO_CLIENTE]);
});

test('ofertar avisa al cliente y a todas las cuentas del proveedor que oferta', function () {
    evoMundo();
    $solicitud = evoAbierta();
    evoOfertar(EVO_TITULAR_7, $solicitud);

    expect(evoUsuarios('oferta_recibida'))->toBe([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE]);
    expect(evoUsuarios('oferta_recibida'))->not->toContain(EVO_TITULAR_8);
});

test('contraofertar avisa a las dos partes sea quien sea el autor', function () {
    evoMundo();
    $solicitud = evoAbierta();
    $de7 = evoOfertar(EVO_TITULAR_7, $solicitud, 'contraoferta', '118');
    app(Negociar::class)->contraofertar(Negociar::LADO_CLIENTE, EVO_CLIENTE, $de7->id, '120', null, (string) Str::uuid());

    expect(evoUsuarios('oferta_recibida', 1))->toBe([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE]);
});

test('rechazar y retirar avisan a las dos partes', function () {
    evoMundo();
    $solicitud = evoAbierta();
    $de7 = evoOfertar(EVO_TITULAR_7, $solicitud, 'contraoferta', '118');
    app(Negociar::class)->rechazar(Negociar::LADO_CLIENTE, EVO_CLIENTE, $de7->id);
    $de8 = evoOfertar(EVO_TITULAR_8, $solicitud);
    app(Negociar::class)->retirar(Negociar::LADO_PROVEEDOR, EVO_TITULAR_8, $de8->id);

    expect(evoUsuarios('oferta_rechazada'))->toBe([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE])
        ->and(evoUsuarios('oferta_retirada_por_autor'))->toBe([EVO_TITULAR_8, EVO_CLIENTE]);
});

test('cancelar una abierta sin ofertas avisa al propio cliente', function () {
    evoMundo();
    $solicitud = evoAbierta();
    app(CerrarNegociacionPorCancelacion::class)->handle(new SolicitudCancelada($solicitud, 1, null, 'abierta', 'cliente', 'Ya no la necesito'));

    expect(evoUsuarios('solicitud_cancelada'))->toBe([EVO_CLIENTE]);
    expect(evoAvisos('solicitud_cancelada'))->toBeEmpty();
});

test('cancelar con ofertas avisa al cliente y a los proveedores con oferta vigente', function () {
    evoMundo();
    $solicitud = evoAbierta();
    evoOfertar(EVO_TITULAR_7, $solicitud);
    app(CerrarNegociacionPorCancelacion::class)->handle(new SolicitudCancelada($solicitud, 1, null, 'con_ofertas', 'cliente', 'Ya no la necesito'));

    expect(evoUsuarios('solicitud_cancelada'))->toBe([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE]);
});

test('rescindir, de cualquiera de las partes y por mutuo acuerdo, avisa a las dos', function () {
    evoMundo();
    $solicitud = evoAbierta();
    app(CerrarNegociacionPorRescision::class)->handle(new SolicitudRescindida($solicitud, 1, EVO_CLIENTE, 7, 'adjudicada', 'proveedor', 'No cumplió lo acordado con el lote'));
    app(CerrarNegociacionPorRescision::class)->handle(new SolicitudRescindida($solicitud, 1, EVO_CLIENTE, 7, 'adjudicada', 'mutuo', 'Acuerdo de las dos partes'));

    expect(evoUsuarios('solicitud_rescindida', 0))->toBe([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE])
        ->and(evoUsuarios('solicitud_rescindida', 1))->toBe([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE])
        ->and(evoAvisos('solicitud_rescindida'))->toHaveCount(1);
});

test('rescindir sin que la solicitud quedara republicada sigue avisando solicitud_rescindida', function () {
    evoMundo();
    Esquema::migrar(['agrega_republicacion_a_sol_solicitudes_servicio']);
    $solicitud = evoAbierta();

    app(CerrarNegociacionPorRescision::class)->handle(new SolicitudRescindida($solicitud, 1, EVO_CLIENTE, 7, 'adjudicada', 'proveedor', 'No cumplió lo acordado con el lote'));

    expect(evoAvisos('solicitud_rescindida'))->toHaveCount(1)
        ->and(evoAvisos('solicitud_republicada'))->toBeEmpty();
});

test('rescindir por baja de la cuenta del proveedor, con la solicitud ya republicada, avisa solicitud_republicada al cliente con el id de la copia', function () {
    evoMundo();
    Esquema::migrar(['agrega_republicacion_a_sol_solicitudes_servicio']);
    $solicitud = evoAbierta();
    // `DarDeBajaTodosMisTrabajos` ya republicó la cancelada, en la misma transacción, antes de este aviso (ADR 0047/0099 §D).
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['republicada_en_id' => 777]);

    app(CerrarNegociacionPorRescision::class)->handle(new SolicitudRescindida($solicitud, 1, EVO_CLIENTE, 7, 'adjudicada', 'proveedor', 'El proveedor dio de baja su cuenta'));

    $avisos = evoAvisos('solicitud_republicada');
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0][1])->toBe([EVO_CLIENTE])
        ->and(evoAvisos('solicitud_rescindida'))->toBeEmpty();

    $evento = Event::dispatched(AvisoDeNegociacion::class)->map(fn (array $llamada): AvisoDeNegociacion => $llamada[0])->firstWhere('tipo', 'solicitud_republicada');
    expect($evento->parametros)->toBe(['solicitud' => 777, 'dato_solicitud_republicada_en' => 777]);
});

test('la contraparte de una rescisión no recibe el motivo en ningún aviso (decisión del 21/12/2026)', function () {
    evoMundo();
    Esquema::migrar(['agrega_republicacion_a_sol_solicitudes_servicio']);
    $solicitud = evoAbierta();

    app(CerrarNegociacionPorRescision::class)->handle(new SolicitudRescindida($solicitud, 1, EVO_CLIENTE, 7, 'adjudicada', 'proveedor', 'No cumplió lo acordado con el lote'));

    $evento = Event::dispatched(AvisoDeNegociacion::class)->map(fn (array $llamada): AvisoDeNegociacion => $llamada[0])->firstWhere('tipo', 'solicitud_rescindida');
    expect($evento->parametros)->not->toHaveKey('motivo');

    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['republicada_en_id' => 778]);
    app(CerrarNegociacionPorRescision::class)->handle(new SolicitudRescindida($solicitud, 1, EVO_CLIENTE, 7, 'adjudicada', 'proveedor', 'El proveedor dio de baja su cuenta'));

    $eventoRepublicada = Event::dispatched(AvisoDeNegociacion::class)->map(fn (array $llamada): AvisoDeNegociacion => $llamada[0])->firstWhere('tipo', 'solicitud_republicada');
    expect($eventoRepublicada->parametros)->not->toHaveKey('motivo');
});

test('trabajo terminado avisa solo a la contraparte de quien finalizó y sincroniza a las dos partes', function (string $parte, array $avisados) {
    evoMundo();
    $solicitud = evoAbierta();
    app(AvisarFinalizacion::class)->handle(new SolicitudFinalizada($solicitud, EVO_CLIENTE, 7, '10000.00', $parte));

    $aviso = Event::dispatched(AvisoDeNegociacion::class)->map(fn (array $llamada): AvisoDeNegociacion => $llamada[0])->firstWhere('tipo', 'solicitud_finalizada');

    expect($aviso->usuarios)->toBe($avisados)
        ->and($aviso->parametros['finalizada_por'])->toBe($parte)
        ->and(evoUsuarios('solicitud_finalizada'))->toEqualCanonicalizing([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE]);
})->with([
    'finaliza el operador' => ['proveedor', [EVO_CLIENTE]],
    'finaliza el cliente (1.0.2)' => ['cliente', [EVO_TITULAR_7, EVO_OPERADOR_7]],
    'finaliza un administrador (ADR 0104)' => ['administrador', [EVO_CLIENTE, EVO_TITULAR_7, EVO_OPERADOR_7]],
]);

test('cambiar el precio propuesto avisa al cliente y a los proveedores con oferta', function () {
    evoMundo();
    $solicitud = evoAbierta();
    evoOfertar(EVO_TITULAR_7, $solicitud);
    app(AvisarCambioDePrecio::class)->handle(new PrecioPropuestoCambiado($solicitud, '125', '120'));

    expect(evoUsuarios('precio_cambiado'))->toBe([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE]);
});

test('el mensaje de chat sincroniza tambien a quien lo envia (sus otros dispositivos)', function () {
    evoMundo();
    [$solicitud] = evoAdjudicada();
    app(Mensajeria::class)->enviar(EVO_CLIENTE, $solicitud, (string) Str::uuid(), 'Hola');

    expect(evoUsuarios('mensaje_nuevo'))->toBe([EVO_TITULAR_7, EVO_OPERADOR_7, EVO_CLIENTE]);
});

/*
 * Orden: el aviso de la bandeja se guarda antes de que salga el evento en vivo («el socket avisa, la API decide»).
 */

/**
 * Envuelve el despachador: entrega el aviso real a la bandeja cuando se emite y, al emitir `solicitud.cambio`
 * o `mensaje.nuevo`, anota cuántos avisos del destinatario ya existían en la base.
 *
 * @return object{avisosAlEmitir: array<string, int>, orden: list<string>}
 */
function evoEspiarOrden(int $destinatario): object
{
    Esquema::migrar(['create_ntf_notificaciones_table']);
    DB::table('ntf_notificaciones')->delete();
    $registro = (object) ['avisosAlEmitir' => [], 'orden' => []];

    Event::swap(new class(app('events'), $registro, $destinatario) extends Dispatcher
    {
        public function __construct(private $real, private $registro, private int $destinatario) {}

        public function dispatch($event, $payload = [], $halt = false)
        {
            if ($event instanceof AvisoDeNegociacion) {
                app(EntregarNotificacionDelEvento::class)->handle($event);
                $this->registro->orden[] = 'aviso';
            }

            if ($event instanceof EstadoDeSolicitudCambio) {
                $this->registro->orden[] = 'estado';
            }

            if ($event instanceof SolicitudCambio || $event instanceof MensajeNuevo) {
                $clase = $event instanceof SolicitudCambio ? 'cambio' : 'mensaje';
                $this->registro->orden[] = $clase;
                $this->registro->avisosAlEmitir[$clase] = DB::table('ntf_notificaciones')->where('usuario_id', $this->destinatario)->count();
            }

            return $this->real->dispatch($event, $payload, $halt);
        }
    });

    return $registro;
}

test('ofertar guarda el aviso del cliente antes de emitir solicitud.cambio', function () {
    evoMundo();
    $solicitud = evoAbierta();
    $registro = evoEspiarOrden(EVO_CLIENTE);
    evoOfertar(EVO_TITULAR_7, $solicitud);

    expect($registro->avisosAlEmitir['cambio'])->toBe(1)
        ->and($registro->orden)->toBe(['aviso', 'estado', 'cambio']);
});

test('publicar guarda el aviso de los proveedores antes de emitir solicitud.cambio', function () {
    evoMundo();
    $solicitud = evoAbierta();
    $registro = evoEspiarOrden(EVO_TITULAR_7);
    app(AvisarNuevaSolicitud::class)->handle(new SolicitudAbierta($solicitud, 1, EVO_CLIENTE, '80', '125', 'herbicida', Ubicaciones::DEPARTAMENTO));

    expect($registro->avisosAlEmitir['cambio'])->toBe(1)
        ->and($registro->orden[0])->toBe('aviso');
});

test('un mensaje de chat guarda el aviso del destinatario antes de emitir sus eventos en vivo', function () {
    evoMundo();
    [$solicitud] = evoAdjudicada();
    $registro = evoEspiarOrden(EVO_TITULAR_7);
    app(Mensajeria::class)->enviar(EVO_CLIENTE, $solicitud, (string) Str::uuid(), 'Hola');

    expect($registro->avisosAlEmitir['cambio'])->toBe(1)
        ->and($registro->avisosAlEmitir['mensaje'])->toBe(1)
        ->and($registro->orden[0])->toBe('aviso');
});

test('un rollback de la acción no emite el evento en vivo', function () {
    evoMundo();
    $solicitud = evoAbierta();
    $registro = evoEspiarOrden(EVO_CLIENTE);

    try {
        DB::transaction(function () use ($solicitud): void {
            evoOfertar(EVO_TITULAR_7, $solicitud);

            throw new RuntimeException('falla después de ofertar');
        });
    } catch (RuntimeException) {
    }

    expect($registro->orden)->not->toContain('cambio');
});

test('el push se encola y no se envía en el camino del evento: aviso guardado, evento emitido, push pendiente en cola', function () {
    evoMundo();
    $solicitud = evoAbierta();
    $registro = evoEspiarOrden(EVO_CLIENTE);
    Queue::fake();
    Esquema::migrar(['create_ntf_dispositivos_table', 'agrega_app_y_sesion_a_ntf_dispositivos']);
    app(DispositivosPush::class)->registrar(EVO_CLIENTE, 'tok-cliente', 'android');
    evoOfertar(EVO_TITULAR_7, $solicitud);

    expect($registro->orden)->toBe(['aviso', 'estado', 'cambio'])
        ->and($registro->avisosAlEmitir['cambio'])->toBe(1);
    Queue::assertPushed(EnviarPushDeAviso::class, 1);
});
