<?php

use App\Dominios\Flota\Contratos\DatosDron;
use App\Dominios\Flota\Contratos\DatosEquipoApto;
use App\Dominios\Flota\Contratos\DatosIntegrantesEquipo;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Aplicacion\BloquearContraparte;
use App\Dominios\Negociacion\Aplicacion\Bloqueos;
use App\Dominios\Negociacion\Aplicacion\DestinatariosDeNuevaSolicitud;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\SolicitudParaAviso;
use App\Dominios\Negociacion\Aplicacion\MercadoDeSolicitudes;
use App\Dominios\Negociacion\Aplicacion\Negociar;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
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

/*
 * El bloqueo entre un cliente y un proveedor (ADR 0047, punto 18) y lo que cambia hacia adelante: el mapa, ofertar, los
 * avisos de «Nueva solicitud» y las negociaciones vigentes. Contra el esquema real de solicitudes y negociación en SQLite en
 * memoria, con los contratos de `Proveedores` y `Flota` reemplazados por datos controlados (el mismo mundo de `NegociacionTest`).
 */

uses(TestCase::class);

const BLQ_CLIENTE = 900;
const BLQ_OTRO_CLIENTE = 901;
const BLQ_TITULAR_7 = 701;
const BLQ_OPERADOR_7 = 711;
const BLQ_TITULAR_8 = 702;

function blqMundo(): void
{
    Esquema::migrar([
        'create_sol_cultivos_table', 'agrega_categoria_a_sol_cultivos',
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

    foreach ([1 => [BLQ_CLIENTE, 'Cliente Ana', '70011122'], 2 => [BLQ_OTRO_CLIENTE, 'Cliente Beto', '70033344']] as $id => [$usuario, $nombre, $telefono]) {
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
            7 => new DatosProveedor(7, BLQ_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado', calificacionPromedio: '4.60', calificacionesConteo: 12),
            8 => new DatosProveedor(8, BLQ_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, BLQ_OPERADOR_7, 'Operador Siete', 'aprobado')],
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
            return $usuarioId === BLQ_OPERADOR_7 ? [70] : [];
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
            return $usuarioId === BLQ_OPERADOR_7 ? "/api/personas/{$usuarioId}/foto?firma=prueba" : null;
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
function blqAbierta(string $precio = '125', string $hectareas = '80', int $usuario = BLQ_CLIENTE, int $terreno = 1, bool $conFecha = true): int
{
    [$solicitud] = app(CrearSolicitud::class)->ejecutar($usuario, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => $hectareas,
        'producto_indicado' => 'Glifosato', 'precio_ha_propuesto' => $precio,
        ...($conFecha ? ['ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20'] : []),
    ]);

    return app(PublicarSolicitud::class)->ejecutar($usuario, $solicitud->id)->id;
}

function blqEstado(int $solicitudId): string
{
    return (string) DB::table('sol_solicitudes_servicio')->where('id', $solicitudId)->value('estado');
}

function blqOfertar(int $usuario, int $solicitudId, string $tipo = 'acepta_propuesta', ?string $precio = null, ?string $uuid = null): Oferta
{
    return app(Negociar::class)->ofertar($usuario, $solicitudId, ['uuid_cliente' => $uuid ?? (string) Str::uuid(), 'tipo' => $tipo, 'precio_ha' => $precio])[0];
}

function blqCodigo(callable $accion): string
{
    try {
        $accion();
    } catch (NegociacionInvalida $excepcion) {
        return $excepcion->codigo.':'.$excepcion->estatus;
    }

    return 'sin_error';
}

/** Adjudica la solicitud a la oferta del proveedor 7 y deja el servicio listo para ejecutarse. */
function blqAdjudicada(): array
{
    $solicitud = blqAbierta();
    $oferta = blqOfertar(BLQ_TITULAR_7, $solicitud, 'contraoferta', '118');
    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, BLQ_CLIENTE, $oferta->id);

    return [$solicitud, $oferta];
}

/** Un terreno del cliente 2 (el mundo trae uno solo, del cliente 1). */
function blqTerrenoDelOtroCliente(): int
{
    DB::table('sol_terrenos')->insertOrIgnore([
        'id' => 2, 'cliente_id' => 2, 'nombre' => 'Lote Sur', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA,
        'geometria' => json_encode(['type' => 'Polygon', 'coordinates' => [[[-60.8, -17.8], [-60.7, -17.8], [-60.7, -17.9], [-60.8, -17.9], [-60.8, -17.8]]]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return 2;
}

test('bloquear desde el chat cierra las negociaciones vigentes del par y no toca las de otros', function () {
    blqMundo();
    [$adjudicada] = blqAdjudicada();
    $abierta = blqAbierta();
    $deSiete = blqOfertar(BLQ_TITULAR_7, $abierta);
    $deOcho = blqOfertar(BLQ_TITULAR_8, $abierta);
    $deOtroCliente = blqAbierta('125', '80', BLQ_OTRO_CLIENTE, blqTerrenoDelOtroCliente());
    $delOtroCliente = blqOfertar(BLQ_TITULAR_7, $deOtroCliente);

    [$bloqueo, $creado] = app(BloquearContraparte::class)->bloquear(BLQ_CLIENTE, $adjudicada);

    expect($creado)->toBeTrue()->and($bloqueo->vigente)->toBe(1)->and($bloqueo->bloqueado_por)->toBe('cliente')
        ->and($deSiete->refresh()->estado->value)->toBe('cerrada')->and($deSiete->motivo)->toBe('bloqueo')
        ->and($deOcho->refresh()->estado->value)->toBe('vigente')
        ->and($delOtroCliente->refresh()->estado->value)->toBe('vigente')
        // Sigue habiendo una oferta vigente (la del proveedor 8), así que la solicitud no vuelve a `abierta`.
        ->and(blqEstado($abierta))->toBe('con_ofertas')
        // El servicio adjudicado sigue.
        ->and(blqEstado($adjudicada))->toBe('adjudicada');
    // Cerrar las ofertas no avisa a nadie: el bloqueado no se entera.
    Event::assertNotDispatched(AvisoDeNegociacion::class, fn (AvisoDeNegociacion $e): bool => $e->tipo === 'oferta_cerrada');
});

test('si el proveedor bloqueado era el único con oferta, la solicitud vuelve a abierta', function () {
    blqMundo();
    [$adjudicada] = blqAdjudicada();
    $abierta = blqAbierta();
    blqOfertar(BLQ_TITULAR_7, $abierta);

    app(BloquearContraparte::class)->bloquear(BLQ_TITULAR_7, $adjudicada);

    expect(blqEstado($abierta))->toBe('abierta');
});

test('con un bloqueo vigente el proveedor no ve las solicitudes del cliente en el mapa ni su detalle, y no puede ofertar', function () {
    blqMundo();
    [$adjudicada] = blqAdjudicada();
    $abierta = blqAbierta();
    $deOtro = blqAbierta('125', '80', BLQ_OTRO_CLIENTE, blqTerrenoDelOtroCliente());
    $mercado = app(MercadoDeSolicitudes::class);
    expect($mercado->listar(BLQ_TITULAR_7, [])['items'])->toHaveCount(2);

    app(BloquearContraparte::class)->bloquear(BLQ_CLIENTE, $adjudicada);

    $ids = array_column($mercado->listar(BLQ_TITULAR_7, [])['items'], 'id');
    expect($ids)->toBe([$deOtro])
        ->and(blqCodigo(fn () => $mercado->detalle(BLQ_TITULAR_7, $abierta)))->toBe('solicitud_ajena:404')
        ->and(blqCodigo(fn () => blqOfertar(BLQ_TITULAR_7, $abierta)))->toBe('solicitud_ajena:404')
        // Otro proveedor sí las ve, y el proveedor bloqueado ve las de otros clientes.
        ->and(array_column($mercado->listar(BLQ_TITULAR_8, [])['items'], 'id'))->toContain($abierta, $deOtro)
        ->and(blqOfertar(BLQ_TITULAR_7, $deOtro)->estado->value)->toBe('vigente');
});

test('el bloqueo es simétrico: si lo hace el proveedor pasa lo mismo, y desbloquear devuelve el mapa sin reabrir lo cerrado', function () {
    blqMundo();
    [$adjudicada] = blqAdjudicada();
    $abierta = blqAbierta();
    $oferta = blqOfertar(BLQ_TITULAR_7, $abierta);

    [$bloqueo] = app(BloquearContraparte::class)->bloquear(BLQ_TITULAR_7, $adjudicada);

    expect($bloqueo->bloqueado_por)->toBe('proveedor')
        ->and(app(MercadoDeSolicitudes::class)->listar(BLQ_TITULAR_7, [])['items'])->toHaveCount(0)
        ->and($oferta->refresh()->estado->value)->toBe('cerrada');

    // Solo quien bloqueó lo deshace; la otra parte recibe 404.
    expect(blqCodigo(fn () => app(BloquearContraparte::class)->desbloquear(BLQ_CLIENTE, $bloqueo->id)))->toBe('bloqueo_ajeno:404');
    app(BloquearContraparte::class)->desbloquear(BLQ_TITULAR_7, $bloqueo->id);

    expect(app(MercadoDeSolicitudes::class)->listar(BLQ_TITULAR_7, [])['items'])->toHaveCount(1)
        ->and($oferta->refresh()->estado->value)->toBe('cerrada')
        ->and($bloqueo->refresh()->vigente)->toBeNull()->and($bloqueo->desbloqueado_por_usuario_id)->toBe(BLQ_TITULAR_7);
});

test('los avisos de nueva solicitud no le llegan a un proveedor bloqueado por ese cliente', function () {
    blqMundo();
    [$adjudicada] = blqAdjudicada();
    app(BloquearContraparte::class)->bloquear(BLQ_CLIENTE, $adjudicada);

    $destinatarios = app(DestinatariosDeNuevaSolicitud::class);
    $solicitud = new SolicitudParaAviso('50.0000', null, 'herbicida');

    expect(app(Bloqueos::class)->hayEntre(BLQ_CLIENTE, 7))->toBeTrue()->and(app(Bloqueos::class)->hayEntre(BLQ_OTRO_CLIENTE, 7))->toBeFalse()
        ->and($destinatarios->de($solicitud, BLQ_CLIENTE))->not->toContain(BLQ_TITULAR_7, BLQ_OPERADOR_7)
        ->and($destinatarios->de($solicitud, BLQ_OTRO_CLIENTE))->toContain(BLQ_TITULAR_7);
});

test('solo las dos partes del servicio bloquean, y una solicitud sin adjudicar no se puede bloquear', function () {
    blqMundo();
    [$adjudicada] = blqAdjudicada();
    $abierta = blqAbierta();

    expect(blqCodigo(fn () => app(BloquearContraparte::class)->bloquear(BLQ_OTRO_CLIENTE, $adjudicada)))->toBe('solicitud_ajena:404')
        ->and(blqCodigo(fn () => app(BloquearContraparte::class)->bloquear(BLQ_TITULAR_8, $adjudicada)))->toBe('solicitud_ajena:404')
        ->and(blqCodigo(fn () => app(BloquearContraparte::class)->bloquear(BLQ_CLIENTE, $abierta)))->toBe('solicitud_ajena:404')
        ->and(blqCodigo(fn () => app(BloquearContraparte::class)->bloquear(BLQ_OPERADOR_7, $adjudicada)))->toBe('sin_error');
});
