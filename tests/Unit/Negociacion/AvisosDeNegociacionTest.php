<?php

use App\Dominios\Flota\Contratos\DatosDron;
use App\Dominios\Flota\Contratos\DatosEquipoApto;
use App\Dominios\Flota\Contratos\DatosIntegrantesEquipo;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Aplicacion\Negociar;
use App\Dominios\Negociacion\Aplicacion\ProcesarNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarNuevaSolicitud;
use App\Dominios\Negociacion\Infraestructura\Oyentes\CerrarNegociacionPorCancelacion;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Aplicacion\CrearSolicitud;
use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\RepublicarSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\PrecioPropuestoCambiado;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudCancelada;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Soporte\CuentasFalsas;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\Soporte\Ubicaciones;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Avisos de negociación que salen por `Avisador`: oferta rechazada, retirada por su autor, no adjudicada,
 * solicitud cancelada y oferta vencida. Mismo mundo que `NegociacionTest`.
 */

const AVS_CLIENTE = 900;
const AVS_TITULAR_7 = 701;
const AVS_TITULAR_8 = 702;
const AVS_OPERADOR_7 = 711;
const AVS_OTRO_CLIENTE = 901;

function avsMundo(): void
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

    Event::fake([AvisoDeNegociacion::class, SolicitudAbierta::class, SolicitudCancelada::class, PrecioPropuestoCambiado::class]);
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));
    olaSilencio();

    foreach ([1 => [AVS_CLIENTE, 'Cliente Ana', '70011122'], 2 => [AVS_OTRO_CLIENTE, 'Cliente Beto', '70033344']] as $id => [$usuario, $nombre, $telefono]) {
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
            7 => new DatosProveedor(7, AVS_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado', calificacionPromedio: '4.60', calificacionesConteo: 12),
            8 => new DatosProveedor(8, AVS_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, AVS_OPERADOR_7, 'Operador Siete', 'aprobado')],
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
            return $usuarioId === AVS_OPERADOR_7 ? [70] : [];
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
            return $usuarioId === AVS_OPERADOR_7 ? "/api/personas/{$usuarioId}/foto?firma=prueba" : null;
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
function avsAbierta(string $precio = '125', string $hectareas = '80', int $usuario = AVS_CLIENTE, int $terreno = 1, bool $conFecha = true): int
{
    [$solicitud] = app(CrearSolicitud::class)->ejecutar($usuario, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => $hectareas,
        'producto_indicado' => 'Glifosato', 'precio_ha_propuesto' => $precio,
        ...($conFecha ? ['ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20'] : []),
    ]);

    return app(PublicarSolicitud::class)->ejecutar($usuario, $solicitud->id)->id;
}

function avsEstado(int $solicitudId): string
{
    return (string) DB::table('sol_solicitudes_servicio')->where('id', $solicitudId)->value('estado');
}

function avsOfertar(int $usuario, int $solicitudId, string $tipo = 'acepta_propuesta', ?string $precio = null, ?string $uuid = null): Oferta
{
    return app(Negociar::class)->ofertar($usuario, $solicitudId, ['uuid_cliente' => $uuid ?? (string) Str::uuid(), 'tipo' => $tipo, 'precio_ha' => $precio])[0];
}

/** Los avisos que salieron de un tipo: lista de [claveEvento, usuarios]. */
function avsAvisos(string $tipo): array
{
    return Event::dispatched(AvisoDeNegociacion::class)
        ->map(fn (array $llamada): AvisoDeNegociacion => $llamada[0])
        ->filter(fn (AvisoDeNegociacion $e): bool => $e->tipo === $tipo)
        ->map(fn (AvisoDeNegociacion $e): array => [$e->claveEvento, $e->usuarios])
        ->values()
        ->all();
}

test('rechazar avisa al autor de la oferta y repetir no reavisa', function () {
    avsMundo();
    $solicitud = avsAbierta();
    $oferta = avsOfertar(AVS_TITULAR_7, $solicitud);

    app(Negociar::class)->rechazar(Negociar::LADO_CLIENTE, AVS_CLIENTE, $oferta->id);
    app(Negociar::class)->rechazar(Negociar::LADO_CLIENTE, AVS_CLIENTE, $oferta->id);

    $avisos = collect(avsAvisos('oferta_rechazada'));
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0][0])->toBe("oferta_rechazada:{$oferta->id}")
        ->and($avisos[0][1])->toContain(AVS_TITULAR_7)->not->toContain(AVS_CLIENTE);
});

test('retirar avisa a la contraparte del autor', function () {
    avsMundo();
    $solicitud = avsAbierta();
    $oferta = avsOfertar(AVS_TITULAR_7, $solicitud);

    app(Negociar::class)->retirar(Negociar::LADO_PROVEEDOR, AVS_TITULAR_7, $oferta->id);

    $avisos = collect(avsAvisos('oferta_retirada_por_autor'));
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0][0])->toBe("oferta_retirada_por_autor:{$oferta->id}")
        ->and($avisos[0][1])->toBe([AVS_CLIENTE]);
});

test('aceptar avisa a los proveedores que perdieron y no al ganador', function () {
    avsMundo();
    $solicitud = avsAbierta();
    $de7 = avsOfertar(AVS_TITULAR_7, $solicitud, 'contraoferta', '118');
    $de8 = avsOfertar(AVS_TITULAR_8, $solicitud);

    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, AVS_CLIENTE, $de7->id);

    $avisos = collect(avsAvisos('oferta_no_adjudicada'));
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0][0])->toBe("oferta_no_adjudicada:{$de8->id}")
        ->and($avisos[0][1])->toBe([AVS_TITULAR_8]);
});

test('cancelar avisa a los proveedores con oferta vigente y al cliente solo si no canceló él', function () {
    avsMundo();
    $solicitud = avsAbierta();
    $oferta = avsOfertar(AVS_TITULAR_7, $solicitud);

    app(CerrarNegociacionPorCancelacion::class)->handle(new SolicitudCancelada($solicitud, 1, null, 'con_ofertas', 'administrador', 'Reclamo'));

    expect($oferta->refresh()->estado->value)->toBe('cerrada');
    $avisos = collect(avsAvisos('solicitud_cancelada'));
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0][0])->toBe("solicitud_cancelada:{$solicitud}")
        ->and($avisos[0][1])->toContain(AVS_TITULAR_7)->toContain(AVS_CLIENTE);
});

test('cancelar por reclamo avisa al proveedor adjudicado y al cliente aunque no haya ofertas vigentes', function () {
    avsMundo();
    $solicitud = avsAbierta();

    app(CerrarNegociacionPorCancelacion::class)->handle(new SolicitudCancelada($solicitud, 1, 7, 'en_reclamo', 'administrador', 'Reembolso total'));

    $avisos = collect(avsAvisos('solicitud_cancelada'));
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0][0])->toBe("solicitud_cancelada:{$solicitud}")
        ->and($avisos[0][1])->toContain(AVS_TITULAR_7)->toContain(AVS_CLIENTE);
});

test('si cancela el cliente no se le avisa a él', function () {
    avsMundo();
    $solicitud = avsAbierta();
    avsOfertar(AVS_TITULAR_7, $solicitud);

    app(CerrarNegociacionPorCancelacion::class)->handle(new SolicitudCancelada($solicitud, 1, null, 'con_ofertas', 'cliente', 'Ya no'));

    $avisos = collect(avsAvisos('solicitud_cancelada'));
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0][1])->toContain(AVS_TITULAR_7)->not->toContain(AVS_CLIENTE);
});

test('vencer una oferta avisa a las dos partes una sola vez', function () {
    avsMundo();
    $solicitud = avsAbierta();
    $oferta = avsOfertar(AVS_TITULAR_7, $solicitud);

    Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00'));
    app(ProcesarNegociacion::class)->ejecutar();
    app(ProcesarNegociacion::class)->ejecutar();

    $avisos = collect(avsAvisos('oferta_vencida'));
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0][0])->toBe("oferta_vencida:{$oferta->id}")
        ->and($avisos[0][1])->toContain(AVS_TITULAR_7)->toContain(AVS_CLIENTE);
});

/* Cancelar y volver a solicitar (ADR 0064): la copia emite el mismo `SolicitudAbierta` que publicar y su aviso llega a los elegibles, salvo a quien rescindió la de origen. */

/** Cancela la solicitud (como lo deja la máquina de estados) y la republica; devuelve el id de la copia y entrega su `SolicitudAbierta`. */
function arpRepublicar(int $origenId, array $cancelacion = []): int
{
    DB::table('sol_solicitudes_servicio')->where('id', $origenId)->update(['estado' => 'cancelada', 'cancelada_por' => 'cliente', 'motivo_cancelacion' => 'prueba', ...$cancelacion]);
    [$copia] = app(RepublicarSolicitud::class)->ejecutar(AVS_CLIENTE, $origenId);

    $evento = Event::dispatched(SolicitudAbierta::class)->map(fn (array $llamada): SolicitudAbierta => $llamada[0])->last(fn (SolicitudAbierta $e): bool => $e->solicitudId === $copia->id);
    expect($evento)->not->toBeNull();
    app(AvisarNuevaSolicitud::class)->handle($evento);

    return $copia->id;
}

test('al republicar una cancelada, los proveedores elegibles reciben el aviso de la solicitud nueva, también el que ya había ofertado', function () {
    avsMundo();
    Esquema::migrar(['agrega_republicacion_a_sol_solicitudes_servicio']);
    $origen = avsAbierta();
    avsOfertar(AVS_TITULAR_7, $origen);

    $copia = arpRepublicar($origen);

    $avisos = collect(avsAvisos('nueva_solicitud_abierta'))->firstWhere(0, "nueva_solicitud_abierta:{$copia}");
    expect($copia)->not->toBe($origen)
        ->and($avisos)->not->toBeNull()
        ->and($avisos[1])->toContain(AVS_TITULAR_7)->toContain(AVS_TITULAR_8)->not->toContain(AVS_CLIENTE);
});

test('el proveedor que rescindió la solicitud de origen no recibe el aviso de la copia y el otro sí', function () {
    avsMundo();
    Esquema::migrar(['agrega_republicacion_a_sol_solicitudes_servicio']);
    $origen = avsAbierta();

    $copia = arpRepublicar($origen, ['rescindida_por' => 'proveedor', 'rescindida_en' => now(), 'proveedor_id' => 7]);

    $avisos = collect(avsAvisos('nueva_solicitud_abierta'))->firstWhere(0, "nueva_solicitud_abierta:{$copia}");
    expect($avisos[1])->toContain(AVS_TITULAR_8)->not->toContain(AVS_TITULAR_7);
});

/* Registro de cada aviso de nueva solicitud (ADR 0099, B): una fila por cuenta avisada, y ofertar la responde. */

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Infraestructura\Eloquent\Configuracion;
use App\Dominios\Negociacion\Aplicacion\OleadasDeAvisos;
use App\Dominios\Negociacion\Aplicacion\RegistroDeAvisos;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Dominio\ResultadoDeAviso;
use App\Dominios\Negociacion\Infraestructura\Eloquent\AvisoDeSolicitud;
use App\Dominios\Notificaciones\Contratos\PreferenciasDeCategorias;

/** Abre una solicitud y entrega su `SolicitudAbierta` al oyente, como lo haría el despachador de eventos. */
function avsAvisarAbierta(): int
{
    $id = avsAbierta();
    $evento = Event::dispatched(SolicitudAbierta::class)->map(fn (array $llamada): SolicitudAbierta => $llamada[0])->last(fn (SolicitudAbierta $e): bool => $e->solicitudId === $id);
    expect($evento)->not->toBeNull();
    app(AvisarNuevaSolicitud::class)->handle($evento);

    return $id;
}

test('al avisar una nueva solicitud queda un registro pendiente por cada cuenta avisada, y reavisar no lo duplica', function () {
    avsMundo();
    $solicitud = avsAvisarAbierta();

    $filas = AvisoDeSolicitud::query()->where('solicitud_id', $solicitud)->orderBy('usuario_id')->get();
    expect($filas->pluck('usuario_id')->all())->toBe([AVS_TITULAR_7, AVS_TITULAR_8, AVS_OPERADOR_7])
        ->and($filas->pluck('proveedor_id')->all())->toBe([7, 8, 7])
        ->and($filas->every(fn (AvisoDeSolicitud $f): bool => $f->ciclo === 1 && $f->paso === 1 && $f->resultado === ResultadoDeAviso::Pendiente && $f->avisado_en !== null && $f->entregado_en === null && $f->visto_en === null && $f->respondido_en === null))->toBeTrue();

    app(RegistroDeAvisos::class)->registrar($solicitud, [AVS_TITULAR_7, AVS_TITULAR_8, AVS_OPERADOR_7]);
    expect(AvisoDeSolicitud::query()->where('solicitud_id', $solicitud)->count())->toBe(3);
});

test('ofertar o contraofertar pasa el aviso de la cuenta a oferto con su fecha, y no toca el de las demás', function () {
    avsMundo();
    $solicitud = avsAvisarAbierta();

    avsOfertar(AVS_TITULAR_7, $solicitud);

    $siete = AvisoDeSolicitud::query()->where('solicitud_id', $solicitud)->where('usuario_id', AVS_TITULAR_7)->firstOrFail();
    $ocho = AvisoDeSolicitud::query()->where('solicitud_id', $solicitud)->where('usuario_id', AVS_TITULAR_8)->firstOrFail();
    expect($siete->resultado)->toBe(ResultadoDeAviso::Oferto)->and($siete->respondido_en)->not->toBeNull()
        ->and($ocho->resultado)->toBe(ResultadoDeAviso::Pendiente)->and($ocho->respondido_en)->toBeNull();

    // La contraoferta del proveedor conserva el resultado ya registrado.
    $oferta = Oferta::query()->where('solicitud_id', $solicitud)->firstOrFail();
    app(Negociar::class)->contraofertar('cliente', AVS_CLIENTE, $oferta->id, '140', null, null);
    app(Negociar::class)->contraofertar('proveedor', AVS_TITULAR_7, (int) Oferta::query()->where('solicitud_id', $solicitud)->latest('id')->value('id'), '130', null, null);
    expect($siete->refresh()->resultado)->toBe(ResultadoDeAviso::Oferto);
});

test('un aviso en visto que oferta pasa a oferto, y uno ya omitido no se pisa', function () {
    avsMundo();
    $solicitud = avsAvisarAbierta();
    AvisoDeSolicitud::query()->where('usuario_id', AVS_TITULAR_7)->update(['resultado' => 'en_visto']);

    app(RegistroDeAvisos::class)->oferto(AVS_TITULAR_7, $solicitud);
    app(RegistroDeAvisos::class)->omitir(AVS_TITULAR_8, $solicitud);
    app(RegistroDeAvisos::class)->oferto(AVS_TITULAR_8, $solicitud);

    expect(AvisoDeSolicitud::query()->where('usuario_id', AVS_TITULAR_7)->value('resultado'))->toBe(ResultadoDeAviso::Oferto)
        ->and(AvisoDeSolicitud::query()->where('usuario_id', AVS_TITULAR_8)->value('resultado'))->toBe(ResultadoDeAviso::Omitio);
});

test('entregado y visto marcan la fecha solo la primera vez', function () {
    avsMundo();
    $solicitud = avsAvisarAbierta();
    $registro = app(RegistroDeAvisos::class);

    $registro->entregado(AVS_TITULAR_7, $solicitud);
    $primera = AvisoDeSolicitud::query()->where('usuario_id', AVS_TITULAR_7)->firstOrFail()->entregado_en;
    Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00'));
    $registro->entregado(AVS_TITULAR_7, $solicitud);
    $registro->visto(AVS_TITULAR_7, $solicitud);
    Carbon::setTestNow(Carbon::parse('2026-12-10 11:00:00'));
    $registro->visto(AVS_TITULAR_7, $solicitud);

    $fila = AvisoDeSolicitud::query()->where('usuario_id', AVS_TITULAR_7)->firstOrFail();
    expect($fila->entregado_en->equalTo($primera))->toBeTrue()
        ->and($fila->visto_en->toDateTimeString())->toBe('2026-12-10 10:00:00')
        ->and($fila->resultado)->toBe(ResultadoDeAviso::Pendiente);
});

test('omitir marca omitio con su fecha, es repetible y no se puede tras ofertar', function () {
    avsMundo();
    $solicitud = avsAvisarAbierta();
    $registro = app(RegistroDeAvisos::class);

    $registro->omitir(AVS_TITULAR_8, $solicitud);
    $fila = AvisoDeSolicitud::query()->where('usuario_id', AVS_TITULAR_8)->firstOrFail();
    expect($fila->resultado)->toBe(ResultadoDeAviso::Omitio)->and($fila->respondido_en->toDateTimeString())->toBe('2026-12-10 09:00:00');

    Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00'));
    $registro->omitir(AVS_TITULAR_8, $solicitud);
    expect($fila->refresh()->respondido_en->toDateTimeString())->toBe('2026-12-10 09:00:00');

    avsOfertar(AVS_TITULAR_7, $solicitud);
    expect(fn () => $registro->omitir(AVS_TITULAR_7, $solicitud))->toThrow(NegociacionInvalida::class);
});

test('el aviso de otra cuenta o de una solicitud sin aviso no existe', function () {
    avsMundo();
    $solicitud = avsAvisarAbierta();
    $registro = app(RegistroDeAvisos::class);

    foreach (['entregado', 'visto', 'omitir'] as $accion) {
        try {
            $registro->{$accion}(AVS_OTRO_CLIENTE, $solicitud);
            $codigo = null;
        } catch (NegociacionInvalida $e) {
            $codigo = [$e->estatus, $e->codigo];
        }
        expect($codigo)->toBe([404, 'aviso_ajeno']);
    }
});

/*
 * Oleadas de avisos (ADR 0099, B): anillos de `tamano_anillo` cuentas (aquí 1), T de la configuración y reloj congelado.
 * Orden del mundo: 701 y 711 (proveedor 7, calificación 4.6) y 702 (proveedor 8, sin calificaciones).
 */

/** Las preferencias de la cuenta, sin tabla: sin horario de silencio salvo el que se indique. */
function olaSilencio(?array $silencio = null): void
{
    app()->instance(PreferenciasDeCategorias::class, new class($silencio) implements PreferenciasDeCategorias
    {
        public function __construct(private ?array $silencio) {}

        public function categoriaEncendida(int $usuarioId, string $categoria): bool
        {
            return true;
        }

        public function fijarCategoria(int $usuarioId, string $categoria, bool $encendida): void {}

        public function silencio(int $usuarioId): array
        {
            return $this->silencio ?? ['activo' => false, 'desde' => '22:00', 'hasta' => '06:00', 'zona' => 'America/La_Paz'];
        }
    });
}

function olaOleadas(int $tamano = 1): OleadasDeAvisos
{
    config(['negociacion.oleadas.tamano_anillo' => $tamano]);

    return app(OleadasDeAvisos::class);
}

function olaUsuarios(int $solicitud, int $ciclo = 1): array
{
    return AvisoDeSolicitud::query()->where('solicitud_id', $solicitud)->where('ciclo', $ciclo)->orderBy('paso')->orderBy('usuario_id')->get()->map(fn (AvisoDeSolicitud $a): string => "{$a->paso}:{$a->usuario_id}")->all();
}

test('al publicar solo se avisa al anillo 1, en el orden de calificación', function () {
    avsMundo();
    olaOleadas();
    $solicitud = avsAvisarAbierta();

    expect(olaUsuarios($solicitud))->toBe(['1:'.AVS_TITULAR_7])
        ->and(avsAvisos('nueva_solicitud_abierta'))->toBe([["nueva_solicitud_abierta:{$solicitud}", [AVS_TITULAR_7]]]);
});

test('pasa al anillo 2 al cumplirse T y no antes, sin repetir cuentas, hasta agotar a los elegibles', function () {
    avsMundo();
    $oleadas = olaOleadas();
    $solicitud = avsAvisarAbierta();

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:04:59'));
    expect($oleadas->avanzar())->toBe(['anillos' => 0, 'en_visto' => 0]);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:05:00'));
    expect($oleadas->avanzar()['anillos'])->toBe(1)
        ->and(olaUsuarios($solicitud))->toBe(['1:'.AVS_TITULAR_7, '2:'.AVS_OPERADOR_7]);

    // Repetir la tarea en el mismo minuto no avisa de nuevo.
    expect($oleadas->avanzar()['anillos'])->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:10:00'));
    $oleadas->avanzar();
    expect(olaUsuarios($solicitud))->toBe(['1:'.AVS_TITULAR_7, '2:'.AVS_OPERADOR_7, '3:'.AVS_TITULAR_8]);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:30:00'));
    expect($oleadas->avanzar()['anillos'])->toBe(0)
        ->and(AvisoDeSolicitud::query()->where('solicitud_id', $solicitud)->count())->toBe(3)
        ->and(collect(avsAvisos('nueva_solicitud_abierta'))->pluck(0)->all())->toBe([
            "nueva_solicitud_abierta:{$solicitud}", "nueva_solicitud_abierta:{$solicitud}:1:2", "nueva_solicitud_abierta:{$solicitud}:1:3",
        ]);
});

test('una solicitud urgente avanza con el T urgente', function () {
    avsMundo();
    $oleadas = olaOleadas();
    $solicitud = avsAvisarAbierta();
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['urgente' => true]);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:01:59'));
    expect($oleadas->avanzar()['anillos'])->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:02:00'));
    expect($oleadas->avanzar()['anillos'])->toBe(1);
});

test('los valores de T y del tamaño del anillo salen de la configuración del panel', function () {
    avsMundo();
    Esquema::migrar(['create_plt_configuraciones_table']);
    foreach (['oleadas.minutos_normal' => '10', 'oleadas.tamano_anillo' => '2'] as $clave => $valor) {
        Configuracion::query()->create(['clave' => $clave, 'valor' => $valor, 'grupo' => 'oleadas', 'es_secreto' => false]);
    }
    $oleadas = app(OleadasDeAvisos::class);
    $solicitud = avsAvisarAbierta();

    expect(olaUsuarios($solicitud))->toBe(['1:'.AVS_TITULAR_7, '1:'.AVS_OPERADOR_7]);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:09:00'));
    expect($oleadas->avanzar()['anillos'])->toBe(0);
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:10:00'));
    expect($oleadas->avanzar()['anillos'])->toBe(1);
});

test('deja de avisar cuando la solicitud queda en acuerdo o cancelada', function (string $estado) {
    avsMundo();
    $oleadas = olaOleadas();
    $solicitud = avsAvisarAbierta();
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['estado' => $estado]);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:10:00'));

    expect($oleadas->avanzar()['anillos'])->toBe(0)
        ->and(AvisoDeSolicitud::query()->where('solicitud_id', $solicitud)->count())->toBe(1);
})->with(['en_acuerdo', 'cancelada', 'adjudicada']);

test('relanzar la solicitud abre un ciclo nuevo que vuelve a empezar por el anillo 1', function () {
    avsMundo();
    $oleadas = olaOleadas();
    $solicitud = avsAvisarAbierta();
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:05:00'));
    $oleadas->avanzar();

    $evento = Event::dispatched(SolicitudAbierta::class)->map(fn (array $llamada): SolicitudAbierta => $llamada[0])->last(fn (SolicitudAbierta $e): bool => $e->solicitudId === $solicitud);
    app(AvisarNuevaSolicitud::class)->handle($evento);

    expect(olaUsuarios($solicitud, 1))->toBe(['1:'.AVS_TITULAR_7, '2:'.AVS_OPERADOR_7])
        ->and(olaUsuarios($solicitud, 2))->toBe(['1:'.AVS_TITULAR_7]);
});

test('quien acumula puntos por rescisión entra en la misma oleada y en el mismo orden que sin ellos', function () {
    avsMundo();
    $real = app(RestriccionesDeCuenta::class);
    app()->instance(RestriccionesDeCuenta::class, new class($real) implements RestriccionesDeCuenta
    {
        public function __construct(private $real) {}

        public function exigirSinRestriccion(int $usuarioId): void
        {
            $this->real->exigirSinRestriccion($usuarioId);
        }

        public function restriccionVigente(int $usuarioId): ?array
        {
            return $this->real->restriccionVigente($usuarioId);
        }

        public function cuentasRestringidas(): array
        {
            return $this->real->cuentasRestringidas();
        }

        public function tienePrioridadBaja(int $usuarioId): bool
        {
            return $usuarioId === AVS_TITULAR_7;
        }

        public function resumenDeLaCuenta(int $usuarioId): array
        {
            return $this->real->resumenDeLaCuenta($usuarioId);
        }
    });
    $oleadas = olaOleadas();
    $solicitud = avsAvisarAbierta();

    // Sin puntos, el titular 7 va primero por su calificación; con la insignia de cumplimiento bajo, también (ADR 0113).
    expect(olaUsuarios($solicitud))->toBe(['1:'.AVS_TITULAR_7]);

    foreach (['09:05:00', '09:10:00'] as $hora) {
        Carbon::setTestNow(Carbon::parse("2026-12-10 {$hora}"));
        $oleadas->avanzar();
    }

    expect(olaUsuarios($solicitud))->toBe(['1:'.AVS_TITULAR_7, '2:'.AVS_OPERADOR_7, '3:'.AVS_TITULAR_8]);
});

test('el aviso sin respuesta pasa a en visto a las 24 horas y no al vencer el paso, y quien omitió no', function () {
    avsMundo();
    $oleadas = olaOleadas(3);
    $solicitud = avsAvisarAbierta();
    app(RegistroDeAvisos::class)->omitir(AVS_TITULAR_8, $solicitud);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:05:00'));
    expect($oleadas->avanzar()['en_visto'])->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-11 08:59:59'));
    expect($oleadas->avanzar()['en_visto'])->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-11 09:00:00'));
    expect($oleadas->avanzar()['en_visto'])->toBe(2)
        ->and(AvisoDeSolicitud::query()->where('usuario_id', AVS_TITULAR_7)->first()->resultado)->toBe(ResultadoDeAviso::EnVisto)
        ->and(AvisoDeSolicitud::query()->where('usuario_id', AVS_TITULAR_8)->first()->resultado)->toBe(ResultadoDeAviso::Omitio);
});

test('las horas para en visto salen de la configuración del panel', function () {
    avsMundo();
    $oleadas = olaOleadas(3);
    config(['negociacion.oleadas.horas_en_visto' => 2]);
    avsAvisarAbierta();

    Carbon::setTestNow(Carbon::parse('2026-12-10 10:59:00'));
    expect($oleadas->avanzar()['en_visto'])->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-10 11:00:00'));
    expect($oleadas->avanzar()['en_visto'])->toBe(3);
});

test('el tiempo en horario de silencio no cuenta para en visto, también el de los días siguientes', function () {
    avsMundo();
    // 09:00 UTC son las 05:00 en La Paz; silencio diario de 04:00 a 05:03 hora local: no cuentan los 3 minutos del primer
    // día ni los 63 del segundo (08:00 a 09:03 UTC del 11), así que el plazo de 24 h se cumple a las 10:06 UTC del 11.
    olaSilencio(['activo' => true, 'desde' => '04:00', 'hasta' => '05:03', 'zona' => 'America/La_Paz']);
    $oleadas = olaOleadas(3);
    avsAvisarAbierta();

    Carbon::setTestNow(Carbon::parse('2026-12-11 10:05:59'));
    expect($oleadas->avanzar()['en_visto'])->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-11 10:06:00'));
    expect($oleadas->avanzar()['en_visto'])->toBe(3);
});

test('mientras la cuenta está en Ocupado su aviso no pasa a en visto', function () {
    avsMundo();
    olaOleadas(3);
    $solicitud = avsAvisarAbierta();

    // El proveedor 8 pasa a «Ocupado» después del aviso.
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, AVS_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado', calificacionPromedio: '4.60', calificacionesConteo: 12),
            8 => new DatosProveedor(8, AVS_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado', disponibilidad: 'ocupado'),
        ],
        [71 => new DatosOperador(71, 7, AVS_OPERADOR_7, 'Operador Siete', 'aprobado')],
    ));
    $oleadas = app(OleadasDeAvisos::class);

    Carbon::setTestNow(Carbon::parse('2026-12-11 09:00:00'));
    expect($oleadas->avanzar()['en_visto'])->toBe(2)
        ->and(AvisoDeSolicitud::query()->where('solicitud_id', $solicitud)->where('usuario_id', AVS_TITULAR_8)->first()->resultado)->toBe(ResultadoDeAviso::Pendiente);
});
