<?php

use App\Dominios\Compartido\Aplicacion\Medios\DetectorDeUbicacion;
use App\Dominios\Compartido\Aplicacion\PaginaPorCursor;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaEnEspera;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaNoAprobada;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\MontoDelServicio;
use App\Dominios\Flota\Contratos\DatosDron;
use App\Dominios\Flota\Contratos\DatosEquipoApto;
use App\Dominios\Flota\Contratos\DatosIntegrantesEquipo;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Aplicacion\CancelarComoProveedor;
use App\Dominios\Negociacion\Aplicacion\ConsultarOfertas;
use App\Dominios\Negociacion\Aplicacion\DestinatariosDeNuevaSolicitud;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\SolicitudParaAviso;
use App\Dominios\Negociacion\Aplicacion\Mensajeria;
use App\Dominios\Negociacion\Aplicacion\MercadoDeSolicitudes;
use App\Dominios\Negociacion\Aplicacion\Negociar;
use App\Dominios\Negociacion\Aplicacion\OleadasDeAvisos;
use App\Dominios\Negociacion\Aplicacion\PreferenciasDeAviso;
use App\Dominios\Negociacion\Aplicacion\Presentacion;
use App\Dominios\Negociacion\Aplicacion\ProcesarNegociacion;
use App\Dominios\Negociacion\Aplicacion\RegistroDeAvisos;
use App\Dominios\Negociacion\Aplicacion\UnTrabajoALaVez;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Dominio\ReglaDePreferente;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\CompararOfertasRequest;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\ContraofertarRequest;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\OfertarRequest;
use App\Dominios\Negociacion\Infraestructura\Oyentes\RegistrarEventoEnElChat;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\EsperaDeCuenta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Aplicacion\GestionarContactosDeReferencia;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Aplicacion\CambiarEstadoDeCliente;
use App\Dominios\Solicitudes\Aplicacion\CambiarPrecioPropuesto;
use App\Dominios\Solicitudes\Aplicacion\CancelarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\CompletarListadoDeSolicitudes;
use App\Dominios\Solicitudes\Aplicacion\CrearSolicitud;
use App\Dominios\Solicitudes\Aplicacion\EditarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\GestionarFotosDeTerreno;
use App\Dominios\Solicitudes\Aplicacion\GestionarTerrenos;
use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\RepublicarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\VisibilidadDeContactosDeReferencia;
use App\Dominios\Solicitudes\Contratos\Eventos\PrecioPropuestoCambiado;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudCancelada;
use App\Dominios\Solicitudes\Contratos\LecturaServiciosDelProveedor;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CambiarPrecioRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CrearSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\SolicitudServicioResource;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Soporte\CuentasFalsas;
use Tests\Soporte\Esquema;
use Tests\Soporte\FotoConUbicacion;
use Tests\Soporte\ProveedoresFalsos;
use Tests\Soporte\Ubicaciones;
use Tests\TestCase;

/*
 * El motor de negociación de punta a punta (`negociacion-contrato.md`): oferta, contraoferta por
 * rondas, adjudicación, chat y mapa; permisos y aislamiento. Contra
 * el ESQUEMA REAL de solicitudes y de negociación (las migraciones, en SQLite en memoria), con los
 * casos de uso reales y con los contratos de `Proveedores` y `Flota` reemplazados por datos controlados.
 *
 * Mundo: cliente 900 (cliente 1) y 901 (cliente 2); proveedor 7 (titular 701, operador 711, equipo 70) y
 * proveedor 8 (titular 702, equipo 80); un terreno de 100 ha en Santa Cruz (departamento y provincia del catálogo).
 */

uses(TestCase::class);

const NEG_CLIENTE = 900;
const NEG_OTRO_CLIENTE = 901;
const NEG_TITULAR_7 = 701;
const NEG_OPERADOR_7 = 711;
const NEG_TITULAR_8 = 702;

function negMundo(): void
{
    Esquema::migrar([
        'create_sol_cultivos_table', 'agrega_categoria_a_sol_cultivos',
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'agrega_cuenta_en_espera_a_sol_clientes',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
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
        'agrega_republicacion_a_sol_solicitudes_servicio',
        'create_flo_dron_fotos_table',
        'create_sol_terreno_fotos_table',
        'create_ntf_notificaciones_table',
        ...Esquema::PENALIZACIONES,
    ]);
    Ubicaciones::sembrar();
    DB::table('sol_departamentos')->insertOrIgnore(['codigo' => '09', 'nombre' => 'Pando', 'created_at' => now(), 'updated_at' => now()]);

    foreach (['sol_cliente_cambios_estado', 'sol_terreno_fotos', 'neg_preferencias', 'neg_mensajes', 'neg_cancelaciones', 'neg_ofertas', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    Event::fake([AvisoDeNegociacion::class, SolicitudAbierta::class, SolicitudCancelada::class, PrecioPropuestoCambiado::class]);
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));

    foreach ([1 => [NEG_CLIENTE, 'Cliente Ana', '70011122'], 2 => [NEG_OTRO_CLIENTE, 'Cliente Beto', '70033344']] as $id => [$usuario, $nombre, $telefono]) {
        DB::table('sol_clientes')->insert(['id' => $id, 'usuario_id' => $usuario, 'nombre' => $nombre, 'telefono' => $telefono, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    }

    DB::table('sol_terrenos')->insert([
        'id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote Norte', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA,
        'geometria' => json_encode(['type' => 'Polygon', 'coordinates' => [[[-60.8, -17.8], [-60.7, -17.8], [-60.7, -17.9], [-60.8, -17.9], [-60.8, -17.8]]]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // Los equipos que citan las ofertas: de ellos sale qué trabajos tiene en marcha cada operador (ADR 0118).
    DB::table('flo_equipos')->delete();
    foreach ([7 => 70, 8 => 80] as $proveedor => $equipo) {
        DB::table('flo_equipos')->insert(['id' => $equipo, 'proveedor_id' => $proveedor, 'operador_id' => $equipo + 1, 'dron_id' => $proveedor * 100, 'vigente_desde' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
    }

    // Sin base de cuentas: el bloqueo de fila se prueba en AccionesSobreCuentaTest.
    app()->instance(CuentasVigentes::class, new class implements CuentasVigentes
    {
        public function bloquear(array $usuarioIds): void {}
    });
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, NEG_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado', calificacionPromedio: '4.60', calificacionesConteo: 12),
            8 => new DatosProveedor(8, NEG_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, NEG_OPERADOR_7, 'Operador Siete', 'aprobado')],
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
            return $usuarioId === NEG_OPERADOR_7 ? [70] : [];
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
            return $usuarioId === NEG_OPERADOR_7 ? "/api/personas/{$usuarioId}/foto?firma=prueba" : null;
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
function negAbierta(string $precio = '125', string $hectareas = '80', int $usuario = NEG_CLIENTE, int $terreno = 1, bool $conFecha = true): int
{
    [$solicitud] = app(CrearSolicitud::class)->ejecutar($usuario, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => $hectareas,
        'producto_indicado' => 'Glifosato', 'precio_ha_propuesto' => $precio,
        ...($conFecha ? ['ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20'] : []),
    ]);

    return app(PublicarSolicitud::class)->ejecutar($usuario, $solicitud->id)->id;
}

function negEstado(int $solicitudId): string
{
    return (string) DB::table('sol_solicitudes_servicio')->where('id', $solicitudId)->value('estado');
}

function negOfertar(int $usuario, int $solicitudId, string $tipo = 'acepta_propuesta', ?string $precio = null, ?string $uuid = null): Oferta
{
    return app(Negociar::class)->ofertar($usuario, $solicitudId, ['uuid_cliente' => $uuid ?? (string) Str::uuid(), 'tipo' => $tipo, 'precio_ha' => $precio])[0];
}

function negCodigo(callable $accion): string
{
    try {
        $accion();
    } catch (NegociacionInvalida $excepcion) {
        return $excepcion->codigo.':'.$excepcion->estatus;
    }

    return 'sin_error';
}

/** Adjudica la solicitud a la oferta del proveedor 7 y deja el servicio listo para ejecutarse. */
function negAdjudicada(): array
{
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id);

    return [$solicitud, $oferta];
}

test('abrir una solicitud exige precio propuesto y teléfono, y la deja visible sin vigencia propia', function () {
    negMundo();

    [$sinPrecio] = app(CrearSolicitud::class)->ejecutar(NEG_CLIENTE, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato', 'ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20',
    ]);

    expect(fn () => app(PublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $sinPrecio->id))->toThrow(SolicitudInvalida::class);

    $abierta = negAbierta();
    $fila = DB::table('sol_solicitudes_servicio')->find($abierta);

    expect(negEstado($abierta))->toBe('abierta')
        ->and($fila->precio_ha_propuesto)->toEqual('125.0000')
        ->and($fila->monto_estimado)->toEqual('10000.00')
        ->and($fila->vence_en)->toBeNull();
    Event::assertDispatched(SolicitudAbierta::class, fn (SolicitudAbierta $e): bool => $e->solicitudId === $abierta && $e->hectareas === '80.0000');
});

test('el mapa muestra lotes, precio y estado sin ningún dato privado del cliente', function () {
    negMundo();
    $solicitud = negAbierta();

    $lista = app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, []);
    $detalle = app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_7, $solicitud);
    $publico = json_encode([$lista, $detalle], JSON_THROW_ON_ERROR);

    expect($lista['items'])->toHaveCount(1)
        ->and($lista['items'][0]['precio_ha_propuesto'])->toBe('125.0000')
        ->and($lista['items'][0]['departamento_codigo'])->toBe(Ubicaciones::DEPARTAMENTO)
        ->and($lista['items'][0]['provincia_codigo'])->toBe(Ubicaciones::PROVINCIA)
        ->and($lista['items'][0])->not->toHaveKeys(['zona', 'zona_id', 'macrorregion'])
        ->and($lista['items'][0]['centro'])->not->toBeNull()
        ->and($lista['items'][0]['terreno'])->toBe(['nombre' => $detalle['terreno']['nombre']])
        ->and($detalle['terreno']['geometria']['type'])->toBe('Polygon')
        ->and($publico)->not->toContain('Cliente Ana')->not->toContain('70011122')->not->toContain('usuario_id');
});

test('el mapa filtra por hectáreas y precio, e ignora el orden por distancia y las coordenadas que mandan las apps viejas', function () {
    negMundo();
    negAbierta('125', '80');
    negAbierta('90', '20');
    $mercado = app(MercadoDeSolicitudes::class);

    expect($mercado->listar(NEG_TITULAR_7, ['hectareas_min' => '50'])['items'])->toHaveCount(1)
        ->and($mercado->listar(NEG_TITULAR_7, ['precio_ha_max' => '100'])['items'])->toHaveCount(1)
        ->and($mercado->listar(NEG_TITULAR_7, ['bbox' => '-61,-18.5,-60,-17'])['items'])->toHaveCount(2)
        ->and($mercado->listar(NEG_TITULAR_7, ['bbox' => '-70,-30,-65,-25'])['items'])->toHaveCount(0)
        ->and($mercado->listar(NEG_TITULAR_7, ['orden' => 'distancia', 'lat' => -17.8, 'lon' => -60.7])['items'][0])->not->toHaveKey('distancia_km')
        ->and(fn () => $mercado->listar(NEG_TITULAR_7, ['bbox' => 'x']))->toThrow(NegociacionInvalida::class);
});

test('el mapa filtra por categoría del catálogo: pastura trae Pasto y Potrero sin importar mayúsculas, y la lista trae la disposición de los lotes', function () {
    negMundo();
    DB::table('sol_cultivos')->delete();
    foreach (['Soya' => 'cultivo', 'Pasto' => 'pastura', 'Potrero' => 'pastura'] as $nombre => $categoria) {
        DB::table('sol_cultivos')->insert(['nombre' => $nombre, 'categoria' => $categoria, 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    $soya = negAbierta();
    $pasto = negAbierta();
    $potrero = negAbierta();
    DB::table('sol_solicitudes_servicio')->where('id', $pasto)->update(['cultivo' => 'pasto', 'disposicion_lotes' => 'separados']);
    DB::table('sol_solicitudes_servicio')->where('id', $potrero)->update(['cultivo' => 'Potrero']);
    $mercado = app(MercadoDeSolicitudes::class);
    $ids = fn (array $filtros): array => collect($mercado->listar(NEG_TITULAR_7, $filtros)['items'])->pluck('id')->sort()->values()->all();

    expect($ids(['categoria_cultivo' => 'pastura']))->toBe([$pasto, $potrero])
        ->and($ids(['categoria_cultivo' => 'cultivo']))->toBe([$soya])
        ->and($ids(['categoria_cultivo' => 'otra']))->toBe([])
        ->and($ids(['categoria_cultivo' => '']))->toBe([$soya, $pasto, $potrero])
        ->and(collect($mercado->listar(NEG_TITULAR_7, [])['items'])->pluck('disposicion_lotes', 'id')->all())
        ->toBe([$potrero => null, $pasto => 'separados', $soya => null])
        ->and(collect($mercado->listar(NEG_TITULAR_7, [])['items'])->pluck('categoria_cultivo', 'id')->all())
        ->toBe([$potrero => 'pastura', $pasto => 'pastura', $soya => 'cultivo']);
});

test('quien no es un proveedor habilitado no ve el mapa', function () {
    negMundo();
    negAbierta();

    expect(negCodigo(fn () => app(MercadoDeSolicitudes::class)->listar(NEG_CLIENTE, [])))->toBe('proveedor_no_habilitado:403');
});

test('un proveedor oferta el precio propuesto y reintentar el mismo uuid devuelve la misma oferta', function () {
    negMundo();
    $solicitud = negAbierta();
    $uuid = (string) Str::uuid();

    [$oferta, $creada] = app(Negociar::class)->ofertar(NEG_TITULAR_7, $solicitud, ['uuid_cliente' => $uuid, 'tipo' => 'acepta_propuesta']);
    [$misma, $creadaOtraVez] = app(Negociar::class)->ofertar(NEG_TITULAR_7, $solicitud, ['uuid_cliente' => $uuid, 'tipo' => 'acepta_propuesta']);

    expect($creada)->toBeTrue()->and($creadaOtraVez)->toBeFalse()
        ->and($misma->id)->toBe($oferta->id)
        ->and($oferta->numero)->toBe(1)->and($oferta->autor)->toBe('proveedor')->and($oferta->tipo)->toBe('acepta_propuesta')
        ->and($oferta->precio_ha)->toBe('125.0000')->and($oferta->monto_estimado)->toBe('10000.00')
        ->and($oferta->estado->value)->toBe('vigente')
        ->and(negEstado($solicitud))->toBe('con_ofertas')
        ->and(Oferta::query()->count())->toBe(1);
    Event::assertDispatched(AvisoDeNegociacion::class, fn (AvisoDeNegociacion $e): bool => $e->tipo === 'oferta_recibida' && $e->usuarios === [NEG_CLIENTE]);
});

test('el operador de un proveedor oferta en nombre de su proveedor y no hay dos negociaciones vigentes', function () {
    negMundo();
    $solicitud = negAbierta();

    $oferta = negOfertar(NEG_OPERADOR_7, $solicitud);

    expect($oferta->proveedor_id)->toBe(7)
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $solicitud)))->toBe('negociacion_vigente:409');
});

test('una contraoferta del proveedor debe tener un precio distinto del propuesto y razonable', function () {
    negMundo();
    $solicitud = negAbierta();

    expect(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '125')))->toBe('precio_igual_propuesto:422')
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '0')))->toBe('precio_invalido:422')
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '99999')))->toBe('precio_excede_maximo:422');

    $oferta = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '110.5');
    expect($oferta->tipo)->toBe('contraoferta')->and($oferta->precio_ha)->toBe('110.5000')->and($oferta->monto_estimado)->toBe('8840.00');
});

test('un proveedor no oferta sobre su propia cuenta de cliente ni sobre una solicitud ya cerrada', function () {
    negMundo();
    DB::table('sol_clientes')->where('id', 2)->update(['usuario_id' => NEG_TITULAR_8]);
    DB::table('sol_terrenos')->insert(['id' => 2, 'cliente_id' => 2, 'nombre' => 'Lote Sur', 'hectareas' => '50.0000', 'acceso_dificil' => false, 'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'created_at' => now(), 'updated_at' => now()]);
    $propia = negAbierta('125', '10', NEG_TITULAR_8, 2);
    $cancelada = negAbierta();
    app(CancelarSolicitud::class)->porCliente(NEG_CLIENTE, $cancelada, 'Cambié de idea');

    expect(negCodigo(fn () => negOfertar(NEG_TITULAR_8, $propia)))->toBe('propia_cuenta:422')
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $cancelada)))->toBe('solicitud_no_abierta:409')
        ->and(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_8, [])['items'])->toHaveCount(0);
});

test('la negociación alterna las partes por rondas y la quinta oferta es definitiva', function () {
    negMundo();
    $solicitud = negAbierta();
    $negociar = app(Negociar::class);

    $o1 = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '120');
    [$o2] = $negociar->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $o1->id, '115', 'Mi presupuesto', null);
    [$o3] = $negociar->contraofertar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $o2->id, '117', null, null);
    [$o4] = $negociar->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $o3->id, '116', null, null);
    [$o5] = $negociar->contraofertar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $o4->id, '116.5', null, null);

    expect([$o2->autor, $o2->numero])->toBe(['cliente', 2])
        ->and([$o3->autor, $o3->numero])->toBe(['proveedor', 3])
        ->and($o5->numero)->toBe(5)->and($o5->es_definitiva)->toBeTrue()
        ->and($o1->refresh()->estado->value)->toBe('reemplazada')
        ->and($o5->estado->value)->toBe('vigente')
        ->and(Oferta::query()->where('proveedor_id', 7)->where('estado', 'vigente')->count())->toBe(1)
        ->and(negCodigo(fn () => $negociar->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $o5->id, '110', null, null)))->toBe('oferta_definitiva:409')
        ->and(negCodigo(fn () => $negociar->contraofertar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $o5->id, '120', null, null)))->toBe('no_es_su_turno:409');
});

test('cada parte solo responde la oferta vigente de la otra', function () {
    negMundo();
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud);
    $negociar = app(Negociar::class);

    expect(negCodigo(fn () => $negociar->aceptar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $oferta->id)))->toBe('no_es_su_turno:409')
        ->and(negCodigo(fn () => $negociar->rechazar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $oferta->id)))->toBe('no_es_su_turno:409')
        ->and(negCodigo(fn () => $negociar->retirar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id)))->toBe('no_es_su_turno:409');
});

test('aceptar una oferta adjudica la solicitud con el precio acordado y cierra las demás', function () {
    negMundo();
    $solicitud = negAbierta();
    $de7 = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    $de8 = negOfertar(NEG_TITULAR_8, $solicitud);

    $aceptada = app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $de7->id);
    $fila = DB::table('sol_solicitudes_servicio')->find($solicitud);

    expect($aceptada->estado->value)->toBe('aceptada')
        ->and($de8->refresh()->estado->value)->toBe('cerrada')
        ->and($fila->estado)->toBe('adjudicada')
        ->and($fila->proveedor_id)->toBe(7)->and($fila->equipo_id)->toBe(70)->and($fila->oferta_adjudicada_id)->toBe($de7->id)
        ->and($fila->precio_ha_acordado)->toEqual('118.0000')
        ->and($fila->monto_estimado)->toEqual('9440.00')
        ->and(app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $de7->id)->id)->toBe($de7->id)
        ->and(negCodigo(fn () => app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $de8->id)))->toBe('solicitud_ya_adjudicada:409');
    Event::assertDispatched(AvisoDeNegociacion::class, fn (AvisoDeNegociacion $e): bool => $e->tipo === 'solicitud_adjudicada' && in_array(NEG_CLIENTE, $e->usuarios, true) && in_array(NEG_TITULAR_7, $e->usuarios, true));
});

test('el proveedor acepta la contraoferta del cliente y esa oferta adjudica', function () {
    negMundo();
    $solicitud = negAbierta();
    $o1 = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '120');
    [$o2] = app(Negociar::class)->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $o1->id, '112.5', null, null);

    app(Negociar::class)->aceptar(Negociar::LADO_PROVEEDOR, NEG_OPERADOR_7, $o2->id);

    expect(negEstado($solicitud))->toBe('adjudicada')
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->value('precio_ha_acordado'))->toEqual('112.5000');
});

/** Adjudica al proveedor 7 un trabajo que empieza el 20 de enero. */
function negTrabajoDelVeinte(?string $inicio = '2027-01-20'): int
{
    [$solicitud] = negAdjudicada();
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['inicio_desde' => $inicio]);

    return $solicitud;
}

function negConFin(?string $fin): int
{
    $solicitud = negAbierta();
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['ventana_desde' => $fin === null ? null : '2027-01-02', 'ventana_hasta' => $fin]);

    return $solicitud;
}

test('con un trabajo en marcha solo se toma otro que termine más de 3 días antes de su inicio', function (?string $inicio, ?string $fin, bool $admite) {
    negMundo();
    negTrabajoDelVeinte($inicio);
    $otra = negConFin($fin);

    expect(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $otra)))->toBe($admite ? 'sin_error' : 'operador_con_trabajo:409')
        // Otro operador no tiene esa limitación.
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_8, $otra)))->toBe('sin_error');
})->with([
    'termina el 16' => ['2027-01-20', '2027-01-16', true],
    'termina el 17' => ['2027-01-20', '2027-01-17', false],
    'termina el 18' => ['2027-01-20', '2027-01-18', false],
    'en marzo' => ['2027-01-20', '2027-03-10', false],
    'el nuevo sin fecha' => ['2027-01-20', null, false],
    'el primero sin fecha' => [null, '2027-01-02', false],
]);

test('terminar o rescindir libera al operador, y un reclamo posterior no lo ocupa', function (string $estado) {
    negMundo();
    $primera = negTrabajoDelVeinte();
    $otra = negConFin('2027-03-10');
    expect(app(UnTrabajoALaVez::class)->de(NEG_OPERADOR_7))->not->toBeNull(); // La cuenta 711 es el operador 71.

    DB::table('sol_solicitudes_servicio')->where('id', $primera)->update(['estado' => $estado]);

    expect(app(UnTrabajoALaVez::class)->de(NEG_OPERADOR_7))->toBeNull()
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $otra)))->toBe('sin_error');
})->with(['finalizada', 'cancelada', 'en_reclamo', 'calificada']);

test('el trabajo en marcha y hasta cuándo se puede ofertar, con el inicio más próximo', function () {
    negMundo();
    $primera = negTrabajoDelVeinte();

    expect(app(UnTrabajoALaVez::class)->de(NEG_OPERADOR_7))->toBe(['solicitud_id' => $primera, 'inicio' => '2027-01-20', 'puede_ofertar_hasta' => '2027-01-16']);

    DB::table('sol_solicitudes_servicio')->where('id', $primera)->update(['inicio_desde' => '2026-12-11']);
    expect(app(UnTrabajoALaVez::class)->de(NEG_OPERADOR_7)['puede_ofertar_hasta'])->toBeNull()
        ->and(app(MercadoDeSolicitudes::class)->detalle(NEG_OPERADOR_7, negConFin('2027-03-10'))['puede_ofertar'])->toBeFalse()
        ->and(app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_8, negConFin('2027-03-10'))['puede_ofertar'])->toBeTrue();
});

test('cerrar un trato retira las demás ofertas del operador sin decirle al cliente por qué', function (string $quienCierra) {
    negMundo();
    $primera = negAbierta();
    $segunda = negConFin('2027-03-10');
    $ganadora = negOfertar(NEG_TITULAR_7, $primera, 'contraoferta', '118');
    $otra = negOfertar(NEG_TITULAR_7, $segunda);
    $ajena = negOfertar(NEG_TITULAR_8, $primera);
    DB::table('sol_solicitudes_servicio')->where('id', $primera)->update(['ventana_desde' => '2027-01-20', 'ventana_hasta' => '2027-01-25']);

    if ($quienCierra === 'cliente') {
        app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $ganadora->id);
    } else {
        [$respuesta] = app(Negociar::class)->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $ganadora->id, '110', null, null);
        app(Negociar::class)->aceptar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $respuesta->id);
    }

    expect($otra->refresh()->estado->value)->toBe('retirada')
        ->and($otra->no_disponible)->toBeTrue()
        ->and($otra->motivo)->toBeNull()
        ->and($ajena->refresh()->estado->value)->toBe('cerrada')
        ->and($ajena->no_disponible)->toBeFalse()
        ->and(negEstado($segunda))->toBe('abierta')
        ->and(DB::table('cal_penalizaciones')->count())->toBe(0)
        ->and(negCodigo(fn () => app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $otra->id)))->toBe('otra_parte_no_disponible:409')
        ->and(negCodigo(fn () => app(Negociar::class)->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $otra->id, '90', null, null)))->toBe('otra_parte_no_disponible:409');

    $avisos = [];
    Event::assertDispatched(AvisoDeNegociacion::class, function (AvisoDeNegociacion $aviso) use ($segunda, &$avisos): bool {
        if ($aviso->solicitudId === $segunda && $aviso->tipo !== 'oferta_recibida') {
            $avisos[] = $aviso;
        }

        return true;
    });
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0]->tipo)->toBe('operador_no_disponible')
        ->and($avisos[0]->usuarios)->toBe([NEG_CLIENTE])
        ->and(array_keys($avisos[0]->parametros))->toBe(['solicitud']);

    // Lo que el cliente recibe de esa oferta no nombra el otro trabajo.
    $visto = app(ConsultarOfertas::class)->una(Negociar::LADO_CLIENTE, NEG_CLIENTE, $otra->id);
    expect($visto['no_disponible'])->toBeTrue()
        ->and(array_column($visto, 'solicitud_id'))->not->toContain($primera)
        ->and(json_encode($visto))->not->toContain('operador_con_trabajo')->not->toContain('en_marcha')->not->toContain('2027-01-2');

    // Liberado, puede volver a ofertar sobre la misma solicitud.
    DB::table('sol_solicitudes_servicio')->where('id', $primera)->update(['estado' => 'finalizada']);
    expect(negOfertar(NEG_TITULAR_7, $segunda)->estado->value)->toBe('vigente');
})->with(['cliente', 'proveedor']);

test('rechazar la última oferta reabre la solicitud y el proveedor no vuelve a ofertar; retirar sí lo permite', function () {
    negMundo();
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud);

    app(Negociar::class)->rechazar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id);

    expect(negEstado($solicitud))->toBe('abierta')
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $solicitud)))->toBe('negociacion_cerrada:409');

    $otra = negOfertar(NEG_TITULAR_8, $solicitud);
    app(Negociar::class)->retirar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_8, $otra->id);
    $nueva = negOfertar(NEG_TITULAR_8, $solicitud, 'contraoferta', '100');

    expect($nueva->numero)->toBe(3)->and(negEstado($solicitud))->toBe('con_ofertas');
});

test('una oferta vencida ya no se responde y el proceso programado reabre la solicitud, que no expira nunca', function () {
    negMundo();
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud);

    Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00'));
    expect(negCodigo(fn () => app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id)))->toBe('oferta_no_vigente:409');

    $resultado = app(ProcesarNegociacion::class)->ejecutar();
    $repetido = app(ProcesarNegociacion::class)->ejecutar();

    expect($resultado['ofertas_vencidas'])->toBe(1)
        ->and($oferta->refresh()->estado->value)->toBe('vencida')
        ->and(negEstado($solicitud))->toBe('abierta')
        ->and($repetido)->toBe(['ofertas_vencidas' => 0]);

    // Un año después la solicitud sin trato sigue abierta: solo se adjudica o la cancela el cliente.
    Carbon::setTestNow(Carbon::parse('2027-12-12 10:00:00'));
    $cierre = app(ProcesarNegociacion::class)->ejecutar();

    expect($cierre)->toBe(['ofertas_vencidas' => 0])
        ->and(negEstado($solicitud))->toBe('abierta');
});

test('la oferta vence por su propio parámetro y la solicitud no la acota', function () {
    negMundo();
    $solicitud = negAbierta();
    config(['negociacion.vigencia_oferta_horas' => 720]);

    $oferta = negOfertar(NEG_TITULAR_7, $solicitud);

    expect($oferta->refresh()->vence_en->equalTo(Carbon::now()->addHours(720)))->toBeTrue();
});

test('una solicitud sin fecha deseada se ofrece, se negocia y se adjudica igual', function () {
    negMundo();
    $solicitud = negAbierta(conFecha: false);
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');

    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id);

    expect(negEstado($solicitud))->toBe('adjudicada')
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->value('ventana_desde'))->toBeNull();
});

test('cambiar el precio propuesto no toca las ofertas vigentes y avisa a los proveedores', function () {
    negMundo();
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud);

    $cambiada = app(CambiarPrecioPropuesto::class)->ejecutar(NEG_CLIENTE, $solicitud, '140');

    expect($cambiada->precio_ha_propuesto)->toBe('140.0000')->and($cambiada->monto_estimado)->toBe('11200.00')
        ->and($oferta->refresh()->precio_ha)->toBe('125.0000');
    Event::assertDispatched(PrecioPropuestoCambiado::class);
});

test('un proveedor solo ve sus ofertas y el cliente solo las de sus solicitudes (aislamiento)', function () {
    negMundo();
    $solicitud = negAbierta();
    $de7 = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    negOfertar(NEG_TITULAR_8, $solicitud, 'contraoferta', '99');
    $consultar = app(ConsultarOfertas::class);

    $propias = $consultar->delProveedor(NEG_TITULAR_7);
    $comparador = $consultar->delCliente(NEG_CLIENTE, $solicitud);

    expect($propias)->toHaveCount(1)->and($propias[0]['precio_ha'])->toBe('118.0000')
        ->and(json_encode($propias))->not->toContain('99.0000')
        ->and(negCodigo(fn () => $consultar->una(Negociar::LADO_PROVEEDOR, NEG_TITULAR_8, $de7->id)))->toBe('oferta_ajena:404')
        ->and(negCodigo(fn () => $consultar->una(Negociar::LADO_CLIENTE, NEG_OTRO_CLIENTE, $de7->id)))->toBe('oferta_ajena:404')
        ->and(negCodigo(fn () => $consultar->delCliente(NEG_OTRO_CLIENTE, $solicitud)))->toBe('solicitud_ajena:404')
        ->and(negCodigo(fn () => app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_OTRO_CLIENTE, $de7->id)))->toBe('oferta_ajena:404')
        ->and($comparador)->toHaveCount(2)
        ->and($comparador[0]['proveedor']['dron']['modelo'])->toBe('Agras T40')
        ->and($comparador[0]['proveedor']['dron']['fotos'][0]['id'])->toBe(1)
        ->and($comparador[0]['proveedor']['calificacion_promedio'])->not->toBeNull();
});

test('las ofertas del proveedor traen el departamento y el lote solo cuando la solicitud quedó adjudicada a él', function () {
    negMundo();
    $solicitud = negAbierta();
    $de7 = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    $consultar = app(ConsultarOfertas::class);

    $antes = $consultar->delProveedor(NEG_TITULAR_7)[0];
    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $de7->id);
    $despues = $consultar->delProveedor(NEG_TITULAR_7)[0];
    $detalle = $consultar->una(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $de7->id);

    expect($antes)->toHaveKeys(['departamento_codigo', 'lote'])->not->toHaveKeys(['zona', 'zona_id'])
        ->and($antes['departamento_codigo'])->toBe(Ubicaciones::DEPARTAMENTO)
        ->and($antes['lote'])->toBeNull()
        ->and($despues['lote'])->toBe(DB::table('sol_terrenos')->where('id', 1)->value('nombre'))
        ->and($despues['departamento_codigo'])->toBe($antes['departamento_codigo'])
        ->and($detalle['lote'])->toBe($despues['lote'])
        ->and(json_encode($consultar->delCliente(NEG_CLIENTE, $solicitud)))->not->toContain('"lote"');
});

test('el contacto del cliente no aparece antes de adjudicar y la solicitud ajena responde 404 en el chat', function () {
    negMundo();
    $solicitud = negAbierta();
    negOfertar(NEG_TITULAR_7, $solicitud);

    expect(negCodigo(fn () => app(Mensajeria::class)->listar(NEG_TITULAR_7, $solicitud, null, 50)))->toBe('solicitud_ajena:404');
});

test('el chat entrega por cursor, es idempotente y solo lo usan las dos partes', function () {
    negMundo();
    [$solicitud] = negAdjudicada();
    $chat = app(Mensajeria::class);
    $uuid = (string) Str::uuid();

    [$m1, $creado] = $chat->enviar(NEG_CLIENTE, $solicitud, $uuid, 'Hola, ¿cuándo llegan?');
    [$mismo, $reintento] = $chat->enviar(NEG_CLIENTE, $solicitud, $uuid, 'Hola, ¿cuándo llegan?');
    [$m2] = $chat->enviar(NEG_OPERADOR_7, $solicitud, (string) Str::uuid(), 'El lunes temprano.');

    $todo = $chat->listar(NEG_CLIENTE, $solicitud, null, 50);
    $nuevos = $chat->listar(NEG_CLIENTE, $solicitud, $m1->id, 50);

    expect($creado)->toBeTrue()->and($reintento)->toBeFalse()->and($mismo->id)->toBe($m1->id)
        ->and($todo['mensajes'])->toHaveCount(2)->and($todo['cursor'])->toBe($m2->id)
        ->and($nuevos['mensajes'])->toHaveCount(1)->and($nuevos['mensajes'][0]->texto)->toBe('El lunes temprano.')
        ->and($chat->marcarLeidos(NEG_CLIENTE, $solicitud, $m2->id))->toBe(1)
        ->and(negCodigo(fn () => $chat->enviar(NEG_CLIENTE, $solicitud, (string) Str::uuid(), str_repeat('x', 1001))))->toBe('mensaje_invalido:422')
        ->and(negCodigo(fn () => $chat->enviar(NEG_TITULAR_8, $solicitud, (string) Str::uuid(), 'Intruso')))->toBe('solicitud_ajena:404')
        ->and(negCodigo(fn () => $chat->enviar(NEG_OTRO_CLIENTE, $solicitud, (string) Str::uuid(), 'Intruso')))->toBe('solicitud_ajena:404');
    Event::assertDispatched(AvisoDeNegociacion::class, fn (AvisoDeNegociacion $e): bool => $e->tipo === 'mensaje_nuevo' && $e->usuarios === [NEG_TITULAR_7, NEG_OPERADOR_7]);
});

test('el chat admite fotos con peso máximo, disco privado, idempotencia y solo las dos partes', function () {
    negMundo();
    [$solicitud] = negAdjudicada();
    $chat = app(Mensajeria::class);
    $uuid = (string) Str::uuid();

    [$foto, $creada] = $chat->enviarFoto(NEG_CLIENTE, $solicitud, $uuid, UploadedFile::fake()->image('lote.jpg')->size(120), '  Así está el lote ');
    [$mismo, $reintento] = $chat->enviarFoto(NEG_CLIENTE, $solicitud, $uuid, UploadedFile::fake()->image('lote.jpg')->size(120), null);

    expect($creada)->toBeTrue()->and($reintento)->toBeFalse()->and($mismo->id)->toBe($foto->id)
        ->and($foto->tipo)->toBe('foto')->and($foto->texto)->toBe('Así está el lote')->and($foto->bytes)->toBeGreaterThan(0)
        ->and($foto->hash)->toHaveLength(64)
        ->and($foto->archivo)->toStartWith("servicios/{$solicitud}/chat/");
    Storage::disk('local')->assertExists($foto->archivo);

    $presentado = Presentacion::mensaje($foto, NEG_CLIENTE);
    expect($presentado['tipo'])->toBe('foto')->and($presentado['url'])->toBe("/api/mensajes/{$foto->id}/archivo")->and($presentado['propio'])->toBeTrue()
        ->and(Presentacion::mensaje($foto, NEG_TITULAR_7)['propio'])->toBeFalse()
        ->and($chat->archivoDeFoto(NEG_OPERADOR_7, $foto->id)[1])->toContain($foto->archivo)
        ->and(negCodigo(fn () => $chat->archivoDeFoto(NEG_TITULAR_8, $foto->id)))->toBe('solicitud_ajena:404')
        ->and(negCodigo(fn () => $chat->archivoDeFoto(NEG_CLIENTE, 99999)))->toBe('evidencia_ajena:404')
        ->and(negCodigo(fn () => $chat->archivoDeFoto(NEG_OTRO_CLIENTE, $foto->id)))->toBe('solicitud_ajena:404')
        ->and(negCodigo(fn () => $chat->enviarFoto(NEG_CLIENTE, $solicitud, (string) Str::uuid(), UploadedFile::fake()->image('grande.jpg')->size(301), null)))->toBe('evidencia_muy_grande:422')
        ->and(negCodigo(fn () => $chat->enviarFoto(NEG_CLIENTE, $solicitud, (string) Str::uuid(), UploadedFile::fake()->image('x.jpg')->size(50), str_repeat('x', 281))))->toBe('mensaje_invalido:422')
        ->and(negCodigo(fn () => $chat->enviarFoto(NEG_OTRO_CLIENTE, $solicitud, (string) Str::uuid(), UploadedFile::fake()->image('x.jpg')->size(50), null)))->toBe('solicitud_ajena:404')
        ->and(negCodigo(fn () => $chat->enviarFoto(NEG_OPERADOR_7, $solicitud, $uuid, UploadedFile::fake()->image('x.jpg')->size(50), null)))->toBe('uuid_en_uso:422')
        ->and($chat->listar(NEG_TITULAR_7, $solicitud, null, 50)['mensajes'])->toHaveCount(1);
    Event::assertDispatched(AvisoDeNegociacion::class, fn (AvisoDeNegociacion $e): bool => $e->tipo === 'mensaje_nuevo' && $e->usuarios === [NEG_TITULAR_7, NEG_OPERADOR_7]);
});

test('los hechos de la solicitud dejan una línea de sistema en el chat, una sola vez, sin autor y sin marcarse como leída', function () {
    negMundo();
    [$solicitud] = negAdjudicada();
    $chat = app(Mensajeria::class);
    $oyente = app(RegistrarEventoEnElChat::class);
    $aviso = new AvisoDeNegociacion('solicitud_finalizada', "solicitud_finalizada:{$solicitud}", ['solicitud' => $solicitud, 'monto' => '9263.00', 'finalizada_por' => 'proveedor'], $solicitud, [NEG_CLIENTE]);

    $oyente->handle($aviso);
    $oyente->handle($aviso);
    $oyente->handle(new AvisoDeNegociacion('ejecucion_iniciada', "ejecucion_iniciada:{$solicitud}", ['solicitud' => $solicitud], $solicitud, [NEG_CLIENTE]));
    $oyente->handle(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:1', ['solicitud' => $solicitud], $solicitud, [NEG_CLIENTE]));
    $chat->enviar(NEG_CLIENTE, $solicitud, (string) Str::uuid(), 'Gracias');

    $pagina = $chat->listar(NEG_CLIENTE, $solicitud, null, 50);
    [$fin, $texto] = $pagina['mensajes'];

    // `ejecucion_iniciada` ya no deja línea en el chat: la ejecución salió de la API (ADR 0052).
    expect($pagina['mensajes'])->toHaveCount(2)
        ->and($fin->tipo)->toBe('sistema')->and($fin->evento)->toBe('servicio_finalizado')->and($fin->autor_rol)->toBe('sistema')
        ->and($fin->autor_usuario_id)->toBeNull()->and($fin->texto)->toBe('El operador finalizó el servicio. Precio final: Bs 9.263,00.')
        ->and(Presentacion::mensaje($fin, NEG_CLIENTE))->toMatchArray(['tipo' => 'sistema', 'evento' => 'servicio_finalizado', 'propio' => false, 'url' => null])
        ->and($texto->tipo)->toBe('texto')
        ->and($chat->marcarLeidos(NEG_TITULAR_7, $solicitud, $texto->id))->toBe(1)
        ->and(DB::table('neg_mensajes')->where('tipo', 'sistema')->whereNotNull('leido_en')->count())->toBe(0);
});

test('si finaliza el cliente desde una app 1.0.2, la línea del chat lo dice', function () {
    negMundo();
    [$solicitud] = negAdjudicada();

    $linea = app(Mensajeria::class)->registrarEvento($solicitud, 'servicio_finalizado', "solicitud_finalizada:{$solicitud}", ['monto' => '9263.00', 'finalizada_por' => 'cliente']);

    expect($linea->evento)->toBe('servicio_finalizado')
        ->and($linea->texto)->toBe('El cliente finalizó el servicio. Precio final: Bs 9.263,00.');
});

test('el chat se cierra al finalizar el trabajo: el historial se lee y nadie más escribe', function (string $estado) {
    negMundo();
    [$solicitud] = negAdjudicada();
    $chat = app(Mensajeria::class);
    $uuid = (string) Str::uuid();
    $chat->enviar(NEG_CLIENTE, $solicitud, $uuid, 'Antes de terminar');
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['estado' => $estado, 'finalizada_en' => Carbon::now()]);

    foreach ([NEG_CLIENTE, NEG_TITULAR_7, NEG_OPERADOR_7] as $cuenta) {
        $pagina = $chat->listar($cuenta, $solicitud, null, 50);

        expect($pagina['solo_lectura'])->toBeTrue()
            ->and(collect($pagina['mensajes'])->pluck('texto'))->toContain('Antes de terminar')
            ->and(negCodigo(fn () => $chat->enviar($cuenta, $solicitud, (string) Str::uuid(), 'Tarde')))->toBe('chat_cerrado:409')
            ->and(negCodigo(fn () => $chat->enviarFoto($cuenta, $solicitud, (string) Str::uuid(), UploadedFile::fake()->image('x.jpg')->size(50), null)))->toBe('chat_cerrado:409');
    }

    // El reintento de un mensaje que ya había entrado sigue devolviéndolo.
    expect($chat->enviar(NEG_CLIENTE, $solicitud, $uuid, 'Antes de terminar')[1])->toBeFalse();
})->with(['finalizada', 'calificada']);

test('con un reclamo abierto el chat sigue abierto y rescindido queda de solo lectura, como antes', function () {
    negMundo();
    [$solicitud] = negAdjudicada();
    $soloLectura = function (string $estado) use ($solicitud): bool {
        DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['estado' => $estado]);

        return app(Mensajeria::class)->listar(NEG_CLIENTE, $solicitud, null, 50)['solo_lectura'];
    };

    expect($soloLectura('en_ejecucion'))->toBeFalse()->and($soloLectura('en_reclamo'))->toBeFalse()->and($soloLectura('cancelada'))->toBeTrue();
});

test('el proveedor adjudicado ya no devuelve la solicitud: la única salida es rescindir', function () {
    negMundo();
    [$solicitud, $oferta] = negAdjudicada();

    expect(negCodigo(fn () => app(CancelarComoProveedor::class)->ejecutar(NEG_TITULAR_7, $solicitud, '  ')))->toBe('motivo_requerido:422')
        ->and(negCodigo(fn () => app(CancelarComoProveedor::class)->ejecutar(NEG_TITULAR_8, $solicitud, 'No me toca')))->toBe('solicitud_ajena:404')
        ->and(negCodigo(fn () => app(CancelarComoProveedor::class)->ejecutar(NEG_TITULAR_7, $solicitud, 'El dron quedó en mantenimiento')))->toBe('usar_rescindir:409');

    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['estado' => 'en_ejecucion']);

    expect(negCodigo(fn () => app(CancelarComoProveedor::class)->ejecutar(NEG_TITULAR_7, $solicitud, 'El dron quedó en mantenimiento')))->toBe('usar_rescindir:409')
        ->and(negEstado($solicitud))->toBe('en_ejecucion')
        ->and($oferta->refresh()->estado->value)->toBe('aceptada')
        ->and(DB::table('neg_cancelaciones')->where('solicitud_id', $solicitud)->count())->toBe(0);
});

test('las preferencias activan, filtran por hectáreas y apagan los avisos de nuevas solicitudes', function () {
    negMundo();
    $preferencias = app(PreferenciasDeAviso::class);
    $solicitud = fn (string $hectareas, ?string $departamento = null, ?string $tipo = null) => new SolicitudParaAviso($hectareas, $departamento, $tipo);

    expect($preferencias->de(NEG_TITULAR_7)['nuevas_solicitudes']['activo'])->toBeTrue()
        ->and($preferencias->coincide(NEG_TITULAR_7, $solicitud('10')))->toBeTrue();

    $preferencias->guardar(NEG_TITULAR_7, ['nuevas_solicitudes' => ['hectareas_minimas' => '50', 'departamentos_trabajo' => ['09']]]);

    expect($preferencias->coincide(NEG_TITULAR_7, $solicitud('49')))->toBeFalse()
        ->and($preferencias->coincide(NEG_TITULAR_7, $solicitud('50', '09')))->toBeTrue()
        ->and($preferencias->coincide(NEG_TITULAR_7, $solicitud('500', '07')))->toBeFalse()
        ->and($preferencias->de(NEG_TITULAR_7)['nuevas_solicitudes']['hectareas_minimas'])->toBe('50.0000')
        ->and(negCodigo(fn () => $preferencias->guardar(NEG_TITULAR_7, ['nuevas_solicitudes' => ['macrorregiones' => ['valles']]])))->toBe('filtro_desconocido:422');

    $preferencias->guardar(NEG_TITULAR_7, ['nuevas_solicitudes' => ['activo' => false]]);

    // Apagar las nuevas solicitudes solo calla el push (ADR 0072): el aviso sigue llegando a la campana.
    expect($preferencias->de(NEG_TITULAR_7)['nuevas_solicitudes']['activo'])->toBeFalse()
        ->and($preferencias->coincide(NEG_TITULAR_7, $solicitud('500')))->toBeTrue()
        // Los booleanos de categoría se retiraron (ADR 0099 §C): las categorías viven en `/api/preferencias/avisos`.
        ->and(array_keys($preferencias->de(NEG_TITULAR_7)))->toBe(['nuevas_solicitudes', 'filtros_disponibles']);
});

test('los montos y las hectáreas son decimales exactos con redondeo a 2 decimales mitad hacia arriba', function () {
    expect(MontoDelServicio::monto('78.5000', '118.0000'))->toBe('9263.00')
        ->and(MontoDelServicio::monto('0.3333', '1.5'))->toBe('0.50')
        ->and(MontoDelServicio::monto('33.3333', '10.0050'))->toBe('333.50')
        ->and(MontoDelServicio::monto('0.1', '0.2'))->toBe('0.02')
        ->and(MontoDelServicio::tope('80', '5'))->toBe('84.0000')
        ->and(MontoDelServicio::porcentaje('40', '80'))->toBe('50.00')
        ->and(MontoDelServicio::porcentaje('90', '80'))->toBe('100.00')
        ->and(MontoDelServicio::hectareasDePorcentaje('33.33', '80'))->toBe('26.6640');
});

test('el cliente sube fotos de su terreno, el operador las ve con URL firmada y un tercero no las toca', function () {
    negMundo();
    $fotos = app(GestionarFotosDeTerreno::class);
    $solicitud = negAbierta();

    $foto = $fotos->subir(NEG_CLIENTE, 1, UploadedFile::fake()->image('borde.jpg')->size(120), '  Borde norte con maleza ');
    $detalle = app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_7, $solicitud);

    expect($foto->descripcion)->toBe('Borde norte con maleza')
        ->and($foto->bytes)->toBeGreaterThan(0)
        ->and($detalle['terreno']['fotos'])->toHaveCount(1)
        ->and($detalle['terreno']['fotos'][0]['url'])->toContain("/api/terrenos/fotos/{$foto->id}/archivo")->toContain('signature=')->toContain('expires=')
        ->and($fotos->ruta($foto->id))->not->toBeNull()
        ->and(count($fotos->listar(NEG_CLIENTE, 1)))->toBe(1);
    Storage::disk('local')->assertExists($foto->archivo);

    expect(fn () => $fotos->subir(NEG_OTRO_CLIENTE, 1, UploadedFile::fake()->image('x.jpg')->size(50), null))->toThrow(SolicitudInvalida::class)
        ->and(fn () => $fotos->listar(NEG_OTRO_CLIENTE, 1))->toThrow(SolicitudInvalida::class)
        ->and(fn () => $fotos->borrar(NEG_OTRO_CLIENTE, 1, $foto->id))->toThrow(SolicitudInvalida::class)
        ->and(DB::table('sol_terreno_fotos')->whereNull('deleted_at')->count())->toBe(1);

    $fotos->borrar(NEG_CLIENTE, 1, $foto->id);
    expect(DB::table('sol_terreno_fotos')->whereNull('deleted_at')->count())->toBe(0)
        ->and($fotos->ruta($foto->id))->toBeNull();
});

test('un terreno admite un máximo de fotos', function () {
    negMundo();
    config(['medios.limites.por_entidad.terreno_fotos' => 2]);
    $fotos = app(GestionarFotosDeTerreno::class);

    $fotos->subir(NEG_CLIENTE, 1, UploadedFile::fake()->image('a.jpg')->size(40), null);
    $fotos->subir(NEG_CLIENTE, 1, UploadedFile::fake()->image('b.jpg')->size(40), null);

    expect(fn () => $fotos->subir(NEG_CLIENTE, 1, UploadedFile::fake()->image('c.jpg')->size(40), null))->toThrow(SolicitudInvalida::class);
});

test('la foto del chat y la del terreno se guardan sin ubicación, con el hash y el peso del archivo guardado', function () {
    negMundo();
    [$solicitud] = negAdjudicada();

    $delChat = app(Mensajeria::class)->enviarFoto(NEG_CLIENTE, $solicitud, (string) Str::uuid(), FotoConUbicacion::subida(), null)[0];
    $delTerreno = app(GestionarFotosDeTerreno::class)->subir(NEG_CLIENTE, 1, FotoConUbicacion::subida(), null);

    foreach ([$delChat, $delTerreno] as $foto) {
        $guardada = (string) Storage::disk('local')->get($foto->archivo);
        expect(DetectorDeUbicacion::lleva($guardada))->toBeFalse()
            ->and($foto->hash)->toBe(hash('sha256', $guardada))
            ->and($foto->bytes)->toBe(strlen($guardada));
    }

    expect(negCodigo(fn () => app(Mensajeria::class)->enviarFoto(NEG_CLIENTE, $solicitud, (string) Str::uuid(), UploadedFile::fake()->createWithContent('rota.jpg', 'no es una foto'), null)))->toBe('foto_ilegible:422');
});

test('el chat de un servicio admite como máximo el límite de fotos y avisa con 422 en español', function () {
    negMundo();
    [$solicitud] = negAdjudicada();
    config(['medios.limites.por_entidad.servicio_chat' => 2]);
    $chat = app(Mensajeria::class);

    $chat->enviarFoto(NEG_CLIENTE, $solicitud, (string) Str::uuid(), UploadedFile::fake()->image('a.jpg')->size(40), null);
    $chat->enviarFoto(NEG_CLIENTE, $solicitud, (string) Str::uuid(), UploadedFile::fake()->image('b.jpg')->size(40), null);

    expect(negCodigo(fn () => $chat->enviarFoto(NEG_CLIENTE, $solicitud, (string) Str::uuid(), UploadedFile::fake()->image('c.jpg')->size(40), null)))->toBe('limite_fotos_del_chat:422');
});

test('el cliente ve la foto de perfil del operador del equipo en la tarjeta de la oferta', function () {
    negMundo();
    [$solicitud] = negAdjudicada();
    $comparador = app(ConsultarOfertas::class)->delCliente(NEG_CLIENTE, $solicitud);

    expect($comparador[0]['proveedor']['foto_url'])->toContain('/api/personas/'.NEG_OPERADOR_7.'/foto');
});

// ── Compuerta de la cuenta aprobada y sin autocontratación (ADR 0046, puntos 10 y 12) ────────────

/** Deja a un proveedor en el estado indicado (la lectura de proveedores de las pruebas es de mentira). */
function negProveedorEn(string $estado, int $id = 7): void
{
    $base = [
        7 => new DatosProveedor(7, NEG_TITULAR_7, 'independiente', 'Proveedor Siete', $estado, calificacionPromedio: '4.60', calificacionesConteo: 12),
        8 => new DatosProveedor(8, NEG_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado'),
    ];
    $base[$id] = new DatosProveedor($id, $id === 7 ? NEG_TITULAR_7 : NEG_TITULAR_8, $id === 7 ? 'independiente' : 'tercero', 'Proveedor', $estado);

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos($base, [71 => new DatosOperador(71, 7, NEG_OPERADOR_7, 'Operador Siete', 'aprobado')]));
}

function negClienteEn(string $estado, int $usuario = NEG_CLIENTE): void
{
    DB::table('sol_clientes')->where('usuario_id', $usuario)->update(['estado' => $estado]);
}

/** @return array{codigo: string, estado: string}|null el rechazo de la compuerta, o `null` si la acción pasó */
function negCompuerta(callable $accion): ?array
{
    try {
        $accion();
    } catch (CuentaNoAprobada $excepcion) {
        return ['codigo' => $excepcion->cuerpo()['codigo'], 'estado' => $excepcion->estado->value];
    }

    return null;
}

test('un proveedor que no está aprobado entra pero no ofrece: 403 cuenta_no_aprobada con su estado', function (string $estado) {
    negMundo();
    $solicitud = negAbierta();
    negProveedorEn($estado);

    expect(negCompuerta(fn () => negOfertar(NEG_TITULAR_7, $solicitud)))->toBe(['codigo' => 'cuenta_no_aprobada', 'estado' => $estado])
        ->and(Oferta::query()->count())->toBe(0);
})->with(['pendiente', 'rechazado', 'suspendido', 'baja']);

test('la cuenta en revisión o con algo por corregir ve el mapa y el detalle, sin datos del cliente (ADR 0094)', function (string $estado) {
    negMundo();
    $solicitud = negAbierta();
    negProveedorEn($estado);
    $mercado = app(MercadoDeSolicitudes::class);

    $detalle = $mercado->detalle(NEG_TITULAR_7, $solicitud);

    expect($mercado->listar(NEG_TITULAR_7, [])['items'])->toHaveCount(1)
        ->and($detalle['id'])->toBe($solicitud)
        ->and($detalle)->not->toHaveKeys(['cliente', 'telefono', 'nombre_cliente', 'documento']);
})->with(['pendiente', 'rechazado']);

test('la cuenta suspendida o dada de baja no ve el mapa (ADR 0094)', function (string $estado) {
    negMundo();
    negAbierta();
    negProveedorEn($estado);

    expect(negCodigo(fn () => app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, [])))->toBe('proveedor_no_habilitado:403');
})->with(['suspendido', 'baja']);

test('el rechazo de la compuerta sale como 403 con el estado y lo que falta', function () {
    $excepcion = new CuentaNoAprobada(EstadoAprobacion::Pendiente, ['verificacion']);

    $respuesta = app(ExceptionHandler::class)->render(Request::create('/api/solicitudes/1/publicar', 'POST', server: ['HTTP_ACCEPT' => 'application/json']), $excepcion);

    expect($respuesta->getStatusCode())->toBe(403)
        ->and(json_decode($respuesta->getContent(), true))->toMatchArray(['codigo' => 'cuenta_no_aprobada', 'estado' => 'pendiente', 'falta' => ['verificacion']]);
});

test('un cliente pendiente arma sus terrenos y borradores pero no publica: 403 cuenta_no_aprobada', function () {
    negMundo();
    negClienteEn('pendiente');

    [$borrador] = app(CrearSolicitud::class)->ejecutar(NEG_CLIENTE, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato', 'ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20', 'precio_ha_propuesto' => '125',
    ]);

    expect(negCompuerta(fn () => app(PublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $borrador->id)))->toBe(['codigo' => 'cuenta_no_aprobada', 'estado' => 'pendiente'])
        ->and(negEstado($borrador->id))->toBe('borrador');

    // Aprobado, publica.
    negClienteEn('aprobado');
    expect(app(PublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $borrador->id)->estado->value)->toBe('abierta');
});

test('un cliente rechazado, suspendido o dado de baja tampoco publica', function (string $estado) {
    negMundo();
    $solicitud = negAbierta();
    negClienteEn('aprobado');
    [$borrador] = app(CrearSolicitud::class)->ejecutar(NEG_CLIENTE, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato', 'ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20', 'precio_ha_propuesto' => '125',
    ]);
    negClienteEn($estado);

    expect(negCompuerta(fn () => app(PublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $borrador->id)))->toBe(['codigo' => 'cuenta_no_aprobada', 'estado' => $estado]);
})->with(['rechazado', 'suspendido', 'baja']);

test('contraofertar y aceptar exigen la cuenta aprobada de cada parte; rechazar y retirar no se frenan', function () {
    negMundo();
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud);

    // El cliente deja de estar aprobado a mitad de la negociación.
    negClienteEn('suspendido');
    expect(negCompuerta(fn () => app(Negociar::class)->contraofertar('cliente', NEG_CLIENTE, $oferta->id, '118', null, null)))->toBe(['codigo' => 'cuenta_no_aprobada', 'estado' => 'suspendido'])
        ->and(negCompuerta(fn () => app(Negociar::class)->aceptar('cliente', NEG_CLIENTE, $oferta->id)))->toBe(['codigo' => 'cuenta_no_aprobada', 'estado' => 'suspendido'])
        ->and(negEstado($solicitud))->toBe('con_ofertas');

    // Salir de la negociación siempre se puede: rechazar no pasa por la compuerta.
    expect(negCompuerta(fn () => app(Negociar::class)->rechazar('cliente', NEG_CLIENTE, $oferta->id)))->toBeNull();
});

test('un proveedor suspendido a mitad de la negociación no contraoferta ni acepta, pero sí retira su oferta', function () {
    negMundo();
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    $respuesta = app(Negociar::class)->contraofertar('cliente', NEG_CLIENTE, $oferta->id, '121', null, null)[0];

    negProveedorEn('suspendido');

    expect(negCompuerta(fn () => app(Negociar::class)->contraofertar('proveedor', NEG_TITULAR_7, $respuesta->id, '119', null, null)))->toBe(['codigo' => 'cuenta_no_aprobada', 'estado' => 'suspendido'])
        ->and(negCompuerta(fn () => app(Negociar::class)->aceptar('proveedor', NEG_TITULAR_7, $respuesta->id)))->toBe(['codigo' => 'cuenta_no_aprobada', 'estado' => 'suspendido']);
});

test('un proveedor no oferta sobre la solicitud de otra cuenta de su misma persona, y no la ve en el mapa', function () {
    negMundo();
    DB::table('sol_terrenos')->insert(['id' => 2, 'cliente_id' => 2, 'nombre' => 'Lote Sur', 'hectareas' => '100.0000', 'acceso_dificil' => false, 'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'created_at' => now(), 'updated_at' => now()]);
    $propia = negAbierta();
    $ajena = negAbierta('125', '80', NEG_OTRO_CLIENTE, 2);

    // Las cuentas 900 (cliente) y 701 (titular del proveedor 7) son de la misma persona.
    app()->instance(LecturaCuentas::class, new CuentasFalsas([NEG_CLIENTE => 55, NEG_TITULAR_7 => 55, NEG_OTRO_CLIENTE => 56]));

    expect(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $propia)))->toBe('propia_cuenta:422')
        ->and(negOfertar(NEG_TITULAR_7, $ajena)->solicitud_id)->toBe($ajena)
        ->and(collect(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, [])['items'])->pluck('id')->all())->toBe([$ajena]);
});

test('también cuenta la persona del operador con cuenta propia del proveedor', function () {
    negMundo();
    $solicitud = negAbierta();

    app()->instance(LecturaCuentas::class, new CuentasFalsas([NEG_CLIENTE => 77, NEG_OPERADOR_7 => 77]));

    expect(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $solicitud)))->toBe('propia_cuenta:422');
});

test('sin persona en común, nadie bloquea a nadie: personas distintas o cuentas sin persona ofertan normal', function () {
    negMundo();
    $solicitud = negAbierta();

    app()->instance(LecturaCuentas::class, new CuentasFalsas([NEG_CLIENTE => 55, NEG_TITULAR_7 => 56]));
    expect(negOfertar(NEG_TITULAR_7, $solicitud)->solicitud_id)->toBe($solicitud);

    app()->instance(LecturaCuentas::class, new CuentasFalsas([NEG_CLIENTE => null, NEG_TITULAR_8 => null]));
    expect(negOfertar(NEG_TITULAR_8, $solicitud)->solicitud_id)->toBe($solicitud);
});

test('el cliente nuevo nace pendiente, la oficina lo aprueba con historial y quien aprobó queda registrado', function () {
    negMundo();
    $cliente = Cliente::query()->where('usuario_id', NEG_CLIENTE)->firstOrFail();
    $cambiar = app(CambiarEstadoDeCliente::class);
    DB::table('sol_clientes')->where('id', $cliente->id)->update(['estado' => 'pendiente']);
    Event::fake([EstadoDeAprobacionCambiado::class]);

    $aprobado = $cambiar->ejecutar($cliente->id, AccionAprobacion::Aprobar, null, 8001);

    expect($aprobado->estado)->toBe(EstadoAprobacion::Aprobado)
        ->and($aprobado->aprobado_por)->toBe(8001)
        ->and($aprobado->aprobado_en)->not->toBeNull();
    Event::assertDispatched(EstadoDeAprobacionCambiado::class, fn (EstadoDeAprobacionCambiado $e): bool => $e->sujetoTipo === 'cliente' && $e->usuariosDestinatarios === [NEG_CLIENTE] && $e->accion === AccionAprobacion::Aprobar);

    // Suspender y reactivar exigen motivo la primera vez y dejan cada paso en el historial.
    expect(fn () => $cambiar->suspender($cliente->id, '', 8001))->toThrow(MotivoRequerido::class);
    $cambiar->suspender($cliente->id, 'Reclamo repetido', 8001);
    $cambiar->reactivar($cliente->id, 8001);

    $pasos = DB::table('sol_cliente_cambios_estado')->where('cliente_id', $cliente->id)->orderBy('id')->get(['estado_anterior', 'estado_nuevo', 'accion', 'actor_usuario_id', 'motivo']);

    expect($pasos->map(fn ($p) => "{$p->estado_anterior}>{$p->estado_nuevo}:{$p->accion}")->all())->toBe(['pendiente>aprobado:aprobar', 'aprobado>suspendido:suspender', 'suspendido>aprobado:rehabilitar'])
        ->and($pasos[1]->motivo)->toBe('Reclamo repetido')
        ->and($pasos->pluck('actor_usuario_id')->unique()->map(fn ($id) => (int) $id)->all())->toBe([8001]);
});

test('el cliente sigue el ciclo único: un rechazado reenvía, y de una baja no se vuelve', function () {
    negMundo();
    $cliente = Cliente::query()->where('usuario_id', NEG_CLIENTE)->firstOrFail();
    $cambiar = app(CambiarEstadoDeCliente::class);
    DB::table('sol_clientes')->where('id', $cliente->id)->update(['estado' => 'pendiente']);
    Event::fake([EstadoDeAprobacionCambiado::class]);

    expect(fn () => $cambiar->ejecutar($cliente->id, AccionAprobacion::Rechazar, null, 8001))->toThrow(MotivoRequerido::class)
        ->and(fn () => $cambiar->ejecutar($cliente->id, AccionAprobacion::Rehabilitar, null, 8001))->toThrow(TransicionDeAprobacionInvalida::class);

    $rechazado = $cambiar->ejecutar($cliente->id, AccionAprobacion::Rechazar, 'Documento ilegible', 8001);
    expect($rechazado->estado)->toBe(EstadoAprobacion::Rechazado)->and($rechazado->motivo_estado)->toBe('Documento ilegible');

    $cambiar->ejecutar($cliente->id, AccionAprobacion::DarDeBaja, 'Cuenta falsa', 8001);

    expect(fn () => $cambiar->ejecutar($cliente->id, AccionAprobacion::Aprobar, null, 8001))->toThrow(TransicionDeAprobacionInvalida::class);
});

test('el total estimado lo calcula el servidor con decimal exacto y ninguna petición lo fija', function () {
    negMundo();
    $solicitud = negAbierta('33.3333', '3');
    $oferta = app(Negociar::class)->ofertar(NEG_TITULAR_7, $solicitud, ['uuid_cliente' => (string) Str::uuid(), 'tipo' => 'contraoferta', 'precio_ha' => '0.3333', 'monto_estimado' => '999999'])[0];

    expect(DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->value('monto_estimado'))->toEqual('100.00')
        ->and($oferta->monto_estimado)->toEqual(MontoDelServicio::monto('3.0000', '0.3333'))
        ->and($oferta->monto_estimado)->toEqual('1.00')
        ->and(Presentacion::oferta($oferta)['monto_estimado'])->toEqual('1.00');

    [$propuesta] = app(CrearSolicitud::class)->ejecutar(NEG_CLIENTE, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato', 'precio_ha_propuesto' => '125', 'monto_estimado' => '1',
    ]);
    expect($propuesta->fresh()->monto_estimado)->toBeNull();

    $cambiada = app(CambiarPrecioPropuesto::class)->ejecutar(NEG_CLIENTE, $propuesta->id, '110.5');

    expect($cambiada->monto_estimado)->toEqual('8840.00');
    foreach ([CrearSolicitudRequest::class, CambiarPrecioRequest::class, OfertarRequest::class, ContraofertarRequest::class] as $request) {
        expect(array_keys((new $request)->rules()))->not->toContain('monto_estimado')->not->toContain('monto_final');
    }
});

test('cada parte justifica su precio en su propio registro y la contraparte la ve sanitizada', function () {
    negMundo();
    [$borrador] = app(CrearSolicitud::class)->ejecutar(NEG_CLIENTE, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato', 'precio_ha_propuesto' => '125', 'justificacion_precio' => "  <b>Tarifa</b> del año\n\tpasado <script>alert(1)</script>  ",
    ]);
    expect($borrador->justificacion_precio)->toBe('Tarifa del año pasado alert(1)');

    $solicitud = app(PublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $borrador->id)->id;
    $detalle = app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_7, $solicitud);
    expect($detalle['justificacion_precio'])->toBe('Tarifa del año pasado alert(1)')
        ->and($detalle['monto_estimado'])->toEqual('10000.00')
        ->and(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, [])['items'][0]['monto_estimado'])->toEqual('10000.00');

    // El proveedor escribe la suya en la oferta; el cliente, la suya en la contraoferta. Ninguno toca la solicitud ni la fila del otro.
    [$o1] = app(Negociar::class)->ofertar(NEG_TITULAR_7, $solicitud, ['uuid_cliente' => (string) Str::uuid(), 'tipo' => 'contraoferta', 'precio_ha' => '140', 'justificacion_precio' => 'Incluye traslado del dron']);
    [$o2] = app(Negociar::class)->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $o1->id, '120', null, null, 'Es lo que pagué el año pasado');
    [$o3] = app(Negociar::class)->contraofertar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $o2->id, '130', null, null, null);

    expect($o1->fresh()->justificacion_precio)->toBe('Incluye traslado del dron')
        ->and($o2->justificacion_precio)->toBe('Es lo que pagué el año pasado')
        ->and($o3->justificacion_precio)->toBeNull()
        ->and(Presentacion::oferta($o2)['justificacion_precio'])->toBe('Es lo que pagué el año pasado')
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->value('justificacion_precio'))->toBe('Tarifa del año pasado alert(1)');

    // Cambiar el precio sin la clave conserva la justificación; con ella (nula) la quita; con texto la reemplaza.
    $cambiar = app(CambiarPrecioPropuesto::class);
    expect($cambiar->ejecutar(NEG_CLIENTE, $solicitud, '126')->justificacion_precio)->toBe('Tarifa del año pasado alert(1)')
        ->and($cambiar->ejecutar(NEG_CLIENTE, $solicitud, '127', '  Subí por el combustible ', true)->justificacion_precio)->toBe('Subí por el combustible')
        ->and($cambiar->ejecutar(NEG_CLIENTE, $solicitud, '128', '   ', true)->justificacion_precio)->toBeNull();
});

test('la justificación del precio tiene un máximo de 500 caracteres en todas las entradas', function () {
    foreach ([CrearSolicitudRequest::class, CambiarPrecioRequest::class, OfertarRequest::class, ContraofertarRequest::class] as $request) {
        $reglas = (new $request)->rules();
        expect(Validator::make(['justificacion_precio' => str_repeat('a', 500)], ['justificacion_precio' => $reglas['justificacion_precio']])->passes())->toBeTrue()
            ->and(Validator::make(['justificacion_precio' => str_repeat('a', 501)], ['justificacion_precio' => $reglas['justificacion_precio']])->fails())->toBeTrue();
    }
});

test('el comparador pone primero al equipo Agrocom sin decirlo (ADR 0119)', function () {
    negMundo();
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, NEG_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado', calificacionPromedio: '4.60', calificacionesConteo: 12),
            8 => new DatosProveedor(8, NEG_TITULAR_8, 'independiente', 'Proveedor Ocho', 'aprobado', esDeAgrocom: true),
        ],
        [],
    ));
    $solicitud = negAbierta();
    negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '110');
    negOfertar(NEG_TITULAR_8, $solicitud, 'contraoferta', '118');

    $filas = app(ConsultarOfertas::class)->delCliente(NEG_CLIENTE, $solicitud);

    expect(array_column($filas, 'proveedor_id'))->toBe([8, 7])
        ->and(strtolower(json_encode($filas, JSON_THROW_ON_ERROR)))->not->toContain('agrocom');
});

test('el comparador ordena y filtra en el servidor sin exponer contacto', function () {
    negMundo();
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, NEG_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado', calificacionPromedio: '4.60', calificacionesConteo: 12),
            8 => new DatosProveedor(8, NEG_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado', calificacionPromedio: '4.90', calificacionesConteo: 1),
            9 => new DatosProveedor(9, 703, 'propio', 'Agrocom', 'aprobado', calificacionPromedio: '3.00', calificacionesConteo: 40),
        ],
        [],
    ));
    $solicitud = negAbierta();
    $o7 = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    $o8 = negOfertar(NEG_TITULAR_8, $solicitud, 'contraoferta', '110');
    $o9 = negOfertar(703, $solicitud, 'contraoferta', '124');
    $consultar = app(ConsultarOfertas::class);
    $ids = fn (array $criterios = []): array => array_map(fn (array $fila): int => $fila['proveedor_id'], $consultar->delCliente(NEG_CLIENTE, $solicitud, $criterios));

    // Recomendado (por defecto): propio primero; luego mayor calificación, y quien tiene pocas calificaciones (8) al final de su grupo.
    expect($ids())->toBe([9, 7, 8])
        ->and($ids(['orden' => 'recomendado']))->toBe([9, 7, 8])
        ->and($ids(['orden' => 'precio']))->toBe([8, 7, 9])
        ->and($ids(['orden' => 'calificacion']))->toBe([7, 9, 8])
        ->and($ids(['orden' => 'reciente']))->toBe([9, 8, 7])
        ->and($ids(['precio_ha_min' => '118', 'precio_ha_max' => '124']))->toBe([9, 7])
        ->and($ids(['monto_max' => '9000']))->toBe([8])
        ->and($ids(['calificacion_min' => '4.5']))->toBe([7, 8])
        ->and($ids(['tipo_proveedor' => 'propio']))->toBe([9])
        ->and($ids(['capacidad_tanque_min' => '40']))->toBe([9, 7, 8])
        ->and($ids(['capacidad_tanque_min' => '40.01']))->toBe([])
        ->and($ids(['tipo_proveedor' => 'tercero', 'precio_ha_max' => '100']))->toBe([]);

    $fila = $consultar->delCliente(NEG_CLIENTE, $solicitud)[0];
    $publico = json_encode($consultar->delCliente(NEG_CLIENTE, $solicitud), JSON_THROW_ON_ERROR);
    expect($fila['proveedor']['tipo'])->toBe('propio')
        ->and($fila)->toHaveKeys(['precio_ha', 'monto_estimado', 'justificacion_precio'])
        ->and($fila['proveedor'])->not->toHaveKeys(['telefono', 'email', 'documento_fiscal', 'disponibilidad'])
        ->and($publico)->not->toContain('70011122')->not->toContain('"telefono"')->not->toContain('"disponibilidad"');

    // Las vigentes van primero: la que el cliente ya rechazó baja al final aunque sea la recomendada.
    app(Negociar::class)->rechazar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $o9->id);
    expect($ids())->toBe([7, 8, 9]);
});

test('el orden y los filtros del comparador rechazan valores inválidos', function () {
    $valida = fn (array $consulta): bool => Validator::make($consulta, CompararOfertasRequest::reglas())->passes();

    expect($valida([]))->toBeTrue()
        ->and($valida(['orden' => 'precio', 'precio_ha_min' => '100.5', 'calificacion_min' => '4.5', 'tipo_proveedor' => 'tercero', 'capacidad_tanque_min' => '30', 'monto_max' => '9000']))->toBeTrue()
        ->and($valida(['orden' => 'distancia']))->toBeFalse()
        ->and($valida(['precio_ha_max' => 'barato']))->toBeFalse()
        ->and($valida(['calificacion_min' => '6']))->toBeFalse()
        ->and($valida(['tipo_proveedor' => 'otro']))->toBeFalse()
        ->and($valida(['precio_ha_min' => '-1']))->toBeFalse()
        ->and($valida(['capacidad_tanque_min' => '-3']))->toBeFalse();
});

test('mis ofertas del proveedor pagan por cursor, de la más nueva a la más vieja, y sin parámetros vienen como antes', function () {
    negMundo();
    $ids = [];
    foreach (['110', '111', '112', '113', '114'] as $precio) {
        $ids[] = negOfertar(NEG_TITULAR_7, negAbierta(), 'contraoferta', $precio)->id;
    }
    negOfertar(NEG_TITULAR_8, negAbierta(), 'contraoferta', '99');
    $consultar = app(ConsultarOfertas::class);
    $idsDe = fn (array $pagina): array => array_column($pagina['ofertas'], 'id');

    $primera = $consultar->delProveedorPaginado(NEG_TITULAR_7, null, null, 2, null);
    $segunda = $consultar->delProveedorPaginado(NEG_TITULAR_7, null, null, 2, $primera['siguiente_cursor']);
    $tercera = $consultar->delProveedorPaginado(NEG_TITULAR_7, null, null, 2, $segunda['siguiente_cursor']);

    expect($idsDe($primera))->toBe([$ids[4], $ids[3]])
        ->and($idsDe($segunda))->toBe([$ids[2], $ids[1]])
        ->and($idsDe($tercera))->toBe([$ids[0]])
        ->and($tercera['siguiente_cursor'])->toBeNull()
        ->and(array_keys($primera['ofertas'][0]))->toBe(array_keys($consultar->delProveedor(NEG_TITULAR_7)[0]))
        ->and(array_column($consultar->delProveedor(NEG_TITULAR_7), 'id'))->toBe(array_reverse($ids))
        ->and(json_encode([$primera, $segunda, $tercera]))->not->toContain('99.0000')
        ->and($consultar->delProveedorPaginado(NEG_TITULAR_7, 'aceptada', null, 2, null)['ofertas'])->toBe([])
        ->and(fn () => $consultar->delProveedorPaginado(NEG_TITULAR_7, null, null, 2, 'cursor-roto'))->toThrow(ValidationException::class)
        ->and(negCodigo(fn () => $consultar->delProveedorPaginado(NEG_CLIENTE, null, null, 2, null)))->toBe('sin_proveedor:404');
});

test('el comparador del cliente pagina sobre su orden y el alcance sigue siendo suyo', function () {
    negMundo();
    $solicitud = negAbierta();
    negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    negOfertar(NEG_TITULAR_8, $solicitud, 'contraoferta', '99');
    $consultar = app(ConsultarOfertas::class);
    $completa = $consultar->delCliente(NEG_CLIENTE, $solicitud, ['orden' => 'precio']);
    $id = fn (array $fila): int => (int) $fila['id'];

    $primera = PaginaPorCursor::deLista($completa, $id, 1, null);
    $segunda = PaginaPorCursor::deLista($completa, $id, 1, $primera['siguiente_cursor']);

    expect($completa)->toHaveCount(2)
        ->and($primera['filas'][0]['precio_ha'])->toBe('99.0000')
        ->and($segunda['filas'][0]['precio_ha'])->toBe('118.0000')
        ->and($segunda['siguiente_cursor'])->toBeNull()
        ->and(PaginaPorCursor::deLista($completa, $id, 50, null)['filas'])->toBe($completa)
        ->and(negCodigo(fn () => $consultar->delCliente(NEG_OTRO_CLIENTE, $solicitud)))->toBe('solicitud_ajena:404');

    $valida = fn (array $consulta): bool => Validator::make($consulta, CompararOfertasRequest::reglas())->passes();
    expect($valida(['limite' => '20', 'cursor' => $primera['siguiente_cursor']]))->toBeTrue()
        ->and($valida(['limite' => '51']))->toBeFalse()
        ->and($valida(['limite' => '0']))->toBeFalse();
});

test('el chat trae los mensajes más viejos con «antes» en el mismo orden y forma, y termina en nulo', function () {
    negMundo();
    [$solicitud] = negAdjudicada();
    $chat = app(Mensajeria::class);
    $ids = [];
    foreach (range(1, 5) as $n) {
        $ids[$n] = $chat->enviar($n % 2 === 0 ? NEG_OPERADOR_7 : NEG_CLIENTE, $solicitud, (string) Str::uuid(), "Mensaje {$n}")[0]->id;
    }
    $textos = fn (array $pagina): array => array_map(fn ($m): string => $m->texto, $pagina['mensajes']);
    $conSistema = fn (array $pagina): array => array_values(array_filter($textos($pagina), fn (string $t): bool => str_starts_with($t, 'Mensaje')));

    $ultimos = $chat->listar(NEG_CLIENTE, $solicitud, null, 2, 0);
    $anteriores = $chat->listar(NEG_CLIENTE, $solicitud, null, 2, $ultimos['cursor_antes']);
    $primeros = $chat->listar(NEG_CLIENTE, $solicitud, null, 2, $anteriores['cursor_antes']);
    $adelante = $chat->listar(NEG_CLIENTE, $solicitud, null, 50);

    expect($textos($ultimos))->toBe(['Mensaje 4', 'Mensaje 5'])
        ->and($ultimos['cursor'])->toBe($ids[5])
        ->and($ultimos['cursor_antes'])->toBe($ids[4])
        ->and($textos($anteriores))->toBe(['Mensaje 2', 'Mensaje 3'])
        ->and($anteriores['cursor_antes'])->toBe($ids[2])
        ->and($conSistema($primeros))->toBe(['Mensaje 1'])
        ->and($primeros['cursor_antes'])->toBeNull()
        ->and($chat->listar(NEG_CLIENTE, $solicitud, null, 2, 1)['mensajes'])->toBe([])
        ->and(array_key_exists('cursor_antes', $adelante))->toBeFalse()
        ->and($adelante['mensajes'][0])->toBeInstanceOf(get_class($ultimos['mensajes'][0]))
        ->and(negCodigo(fn () => $chat->listar(NEG_TITULAR_8, $solicitud, null, 2, 0)))->toBe('solicitud_ajena:404')
        ->and(negCodigo(fn () => $chat->listar(NEG_OTRO_CLIENTE, $solicitud, null, 2, 0)))->toBe('solicitud_ajena:404');
});

// ── Restricciones y cumplimiento a la vista (ADR 0058) ────────────────────────────────────────────

/** Confirma una suspensión de 14 días para la cuenta (la decide un administrador; aquí se siembra su resolución). */
function negSuspender(int $usuario): void
{
    $id = DB::table('cal_restricciones')->insertGetId([
        'sujeto_tipo' => 'proveedor', 'cuenta_usuario_id' => $usuario, 'solicitud_id' => 1, 'nivel' => 'suspension', 'puntos' => 6,
        'motivo' => 'Suma 6 puntos en 90 días.', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('cal_restriccion_resoluciones')->insert([
        'restriccion_id' => $id, 'decision' => 'confirmada', 'desde' => now(), 'hasta' => now()->addDays(14),
        'motivo' => 'Confirmada en el panel.', 'autor_usuario_id' => 50, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('una cuenta con suspensión confirmada no ofrece ni publica: 403 cuenta_restringida, y sin ella sigue igual', function () {
    negMundo();
    $solicitud = negAbierta();
    negSuspender(NEG_TITULAR_7);
    negSuspender(NEG_CLIENTE);

    $rechazo = function (callable $accion): ?string {
        try {
            $accion();
        } catch (CuentaRestringida $excepcion) {
            return $excepcion->cuerpo()['codigo'];
        }

        return null;
    };

    expect($rechazo(fn () => negOfertar(NEG_TITULAR_7, $solicitud)))->toBe('cuenta_restringida')
        ->and($rechazo(fn () => negAbierta(usuario: NEG_CLIENTE)))->toBe('cuenta_restringida')
        ->and(Oferta::query()->count())->toBe(0)
        // Mientras el cliente está sancionado su solicitud está oculta para los demás.
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_8, $solicitud)))->toBe('solicitud_ajena:404');

    // La suspensión es de la cuenta que rescindió: levantada la del cliente, el otro proveedor oferta sin problema.
    DB::table('cal_restriccion_resoluciones')->whereIn('restriccion_id', DB::table('cal_restricciones')->where('cuenta_usuario_id', NEG_CLIENTE)->pluck('id'))->delete();

    expect($rechazo(fn () => negOfertar(NEG_TITULAR_8, $solicitud)))->toBeNull();
});

/** @return array<string, mixed> una penalización firme con `$puntos` puntos de reincidencia */
function negPenalizacion(int $proveedorId, int $usuario, int $puntos): array
{
    return [
        'solicitud_id' => 1, 'parte' => 'proveedor', 'cliente_id' => 1, 'proveedor_id' => $proveedorId, 'cuenta_usuario_id' => $usuario,
        'autor_usuario_id' => $usuario, 'motivo' => 'Rescisión de prueba.', 'puntos' => $puntos, 'created_at' => now(), 'updated_at' => now(),
    ];
}

test('los puntos por rescisión no bajan a un proveedor en el comparador (ADR 0113)', function () {
    negMundo();
    $solicitud = negAbierta();
    negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    negOfertar(NEG_TITULAR_8, $solicitud, 'contraoferta', '110');
    $orden = fn (): array => array_map(fn (array $fila): int => $fila['proveedor_id'], app(ConsultarOfertas::class)->delCliente(NEG_CLIENTE, $solicitud));
    $antes = $orden();

    DB::table('cal_penalizaciones')->insert(negPenalizacion(7, NEG_TITULAR_7, 6));

    expect(app(ConsultarOfertas::class)->delCliente(NEG_CLIENTE, $solicitud)[0]['proveedor']['cumplimiento']['nivel'])->toBe('bajo')
        ->and($orden())->toBe($antes);
});

test('las ofertas del cliente traen el cumplimiento del proveedor y el mapa, el del cliente', function () {
    negMundo();
    $solicitud = negAbierta();
    negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');

    $tarjeta = app(ConsultarOfertas::class)->delCliente(NEG_CLIENTE, $solicitud)[0]['proveedor'];
    $item = app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, [])['items'][0];

    expect($tarjeta['cumplimiento'])->toBe(['porcentaje' => null, 'trabajos' => 0, 'nivel' => 'nuevo'])
        ->and($item['cumplimiento_cliente'])->toBe(['porcentaje' => null, 'trabajos' => 0, 'nivel' => 'nuevo']);
});

test('el mapa entrega los días de urgencia que cuenta el servidor y nulo si no es urgente', function () {
    negMundo();
    $urgente = negAbierta();
    $normal = negAbierta();
    DB::table('sol_solicitudes_servicio')->where('id', $urgente)->update(['urgente' => true, 'fecha_limite' => '2026-12-13']);

    $items = collect(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, [])['items'])->keyBy('id');

    expect($items[$urgente]['dias_restantes'])->toBe(3)
        ->and($items[$normal]['dias_restantes'])->toBeNull();

    DB::table('sol_solicitudes_servicio')->where('id', $urgente)->update(['fecha_limite' => '2026-12-10']);
    expect(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, [])['items'][1]['dias_restantes'])->toBe(0);

    DB::table('sol_solicitudes_servicio')->where('id', $urgente)->update(['fecha_limite' => null]);
    expect(app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_7, $urgente)['dias_restantes'])->toBeNull();
});

test('el mapa trae "urgente" en la lista y el filtro rápido urgente=1 solo trae las urgentes', function () {
    negMundo();
    $urgente = negAbierta();
    $normal = negAbierta();
    DB::table('sol_solicitudes_servicio')->where('id', $urgente)->update(['urgente' => true, 'fecha_limite' => '2026-12-30']);
    $mercado = app(MercadoDeSolicitudes::class);

    $items = collect($mercado->listar(NEG_TITULAR_7, [])['items'])->keyBy('id');

    expect($items[$urgente]['urgente'])->toBeTrue()
        ->and($items[$normal]['urgente'])->toBeFalse()
        ->and($mercado->listar(NEG_TITULAR_7, ['urgente' => '1'])['items'])->toHaveCount(1)
        ->and($mercado->listar(NEG_TITULAR_7, ['urgente' => '1'])['items'][0]['id'])->toBe($urgente)
        ->and($mercado->listar(NEG_TITULAR_7, ['urgente' => '0'])['items'])->toHaveCount(2)
        ->and($mercado->listar(NEG_TITULAR_7, [])['items'])->toHaveCount(2);
});

test('el mapa trae solo la primera foto del terreno como portada, sin datos del cliente y sin consultas por solicitud', function () {
    negMundo();
    $primera = negAbierta();
    negAbierta();
    negAbierta();
    $mercado = app(MercadoDeSolicitudes::class);

    expect($mercado->listar(NEG_TITULAR_7, [])['items'][0]['foto_portada_url'])->toBeNull();

    $fotos = app(GestionarFotosDeTerreno::class);
    $uno = $fotos->subir(NEG_CLIENTE, 1, UploadedFile::fake()->image('a.jpg')->size(80), null);
    $fotos->subir(NEG_CLIENTE, 1, UploadedFile::fake()->image('b.jpg')->size(80), null);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $lista = $mercado->listar(NEG_TITULAR_7, []);
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    foreach ($lista['items'] as $item) {
        expect($item['foto_portada_url'])->toContain("/api/terrenos/fotos/{$uno->id}/archivo")->toContain('signature=')
            ->and($item)->not->toHaveKeys(['cliente', 'cliente_id', 'usuario_id', 'nombre', 'telefono', 'documento', 'direccion', 'nombre']);
    }

    // Una sola ronda de consultas para cualquier cantidad de solicitudes: no crece con ellas.
    expect($consultas)->toBeLessThan(12)
        ->and(json_encode($lista, JSON_THROW_ON_ERROR))->not->toContain('Cliente Ana')->not->toContain('70011122')
        ->and($mercado->detalle(NEG_TITULAR_7, $primera)['foto_portada_url'])->toContain("/api/terrenos/fotos/{$uno->id}/archivo");
});

// ── Cuenta «en espera» (ADR 0066): no es un bloqueo, solo frena lo nuevo ────────────────────────────

/** Pone o quita la espera del cliente de la prueba (la regla del caso de uso se prueba en su propio archivo). */
function negClienteEnEspera(bool $enEspera): void
{
    DB::table('sol_clientes')->where('usuario_id', NEG_CLIENTE)->update($enEspera
        ? ['en_espera_desde' => now(), 'en_espera_motivo' => 'Revisión de la oficina']
        : ['en_espera_desde' => null, 'en_espera_motivo' => null]);
}

/** Pone al proveedor 7 (o a la cuenta que se pida) en espera en la lectura de proveedores de mentira. */
function negProveedorEnEspera(int $usuario = NEG_TITULAR_7): void
{
    $lectura = app(LecturaProveedores::class);
    $lectura->enEspera[$usuario] = new EsperaDeCuenta('2026-12-09T10:00:00-04:00', 'Revisión de la oficina');
}

/** @return array{codigo: string, motivo: ?string}|null */
function negEspera(callable $accion): ?array
{
    try {
        $accion();
    } catch (CuentaEnEspera $excepcion) {
        return ['codigo' => $excepcion->cuerpo()['codigo'], 'motivo' => $excepcion->motivo];
    }

    return null;
}

test('un cliente en espera no publica: 403 cuenta_en_espera, y al quitarlo publica', function () {
    negMundo();
    [$borrador] = app(CrearSolicitud::class)->ejecutar(NEG_CLIENTE, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato', 'ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20', 'precio_ha_propuesto' => '125',
    ]);
    negClienteEnEspera(true);

    expect(negEspera(fn () => app(PublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $borrador->id)))->toBe(['codigo' => 'cuenta_en_espera', 'motivo' => 'Revisión de la oficina'])
        ->and(negEstado($borrador->id))->toBe('borrador');

    negClienteEnEspera(false);

    expect(app(PublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $borrador->id)->estado->value)->toBe('abierta');
});

test('un cliente en espera no republica una cancelada y no queda una copia de más', function () {
    negMundo();
    $cancelada = negAbierta();
    DB::table('sol_solicitudes_servicio')->where('id', $cancelada)->update(['estado' => 'cancelada']);
    $antes = DB::table('sol_solicitudes_servicio')->count();
    negClienteEnEspera(true);

    expect(negEspera(fn () => app(RepublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $cancelada)))->toBe(['codigo' => 'cuenta_en_espera', 'motivo' => 'Revisión de la oficina'])
        ->and(DB::table('sol_solicitudes_servicio')->count())->toBe($antes);
});

test('un cliente en espera sigue con lo suyo: arma borradores y acepta ofertas de lo que ya publicó', function () {
    negMundo();
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    negClienteEnEspera(true);

    [$borrador] = app(CrearSolicitud::class)->ejecutar(NEG_CLIENTE, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80',
        'producto_indicado' => 'Glifosato', 'ventana_desde' => '2026-12-12', 'ventana_hasta' => '2026-12-20', 'precio_ha_propuesto' => '125',
    ]);
    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id);

    expect(negEstado($borrador->id))->toBe('borrador')
        ->and(negEstado($solicitud))->toBe('adjudicada');
});

test('un operador en espera no ve el mercado ni oferta sobre solicitudes nuevas: 403 cuenta_en_espera', function () {
    negMundo();
    $solicitud = negAbierta();
    negProveedorEnEspera();

    $esperado = ['codigo' => 'cuenta_en_espera', 'motivo' => 'Revisión de la oficina'];

    expect(negEspera(fn () => app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, [])))->toBe($esperado)
        ->and(negEspera(fn () => app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_7, $solicitud)))->toBe($esperado)
        ->and(negEspera(fn () => negOfertar(NEG_TITULAR_7, $solicitud)))->toBe($esperado)
        ->and(Oferta::query()->count())->toBe(0)
        // Otra cuenta que no está en espera sigue ofertando.
        ->and(negOfertar(NEG_TITULAR_8, $solicitud)->solicitud_id)->toBe($solicitud);
});

test('un operador en espera conserva su negociación en curso: el cliente le adjudica y el trabajo sigue', function () {
    negMundo();
    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    negProveedorEnEspera();

    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id);

    expect(negEstado($solicitud))->toBe('adjudicada');
});

// ADR 0109: los contactos de referencia son datos de terceros y no salen antes de adjudicar.
test('los contactos de referencia no viajan en el mercado, las ofertas ni el chat y aparecen solo al adjudicar', function () {
    negMundo();
    Esquema::migrar(['create_sec_usuarios_table', 'create_cal_calificaciones_table']);
    $usuarioDelProveedor = (int) app(LecturaProveedores::class)->proveedor(7)->usuarioTitularId;
    foreach ([NEG_CLIENTE => '+59176000001', $usuarioDelProveedor => '+59176000002'] as $usuarioId => $telefono) {
        app(GestionarContactosDeReferencia::class)->agregar($usuarioId, ['nombre' => "Referencia {$telefono}", 'telefono' => $telefono]);
    }

    $solicitud = negAbierta();
    negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');

    $fila = SolicitudServicio::query()->findOrFail($solicitud);
    app(CompletarListadoDeSolicitudes::class)->soloContactos($fila);

    $antes = json_encode([
        app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, []),
        app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_7, $solicitud),
        app(ConsultarOfertas::class)->delCliente(NEG_CLIENTE, $solicitud),
        app(ConsultarOfertas::class)->delProveedor(NEG_TITULAR_7),
        (new SolicitudServicioResource($fila))->resolve(),
    ], JSON_THROW_ON_ERROR);

    expect($antes)->not->toContain('76000001')->not->toContain('76000002')
        // El operador ni siquiera abre el chat antes de adjudicar.
        ->and(negCodigo(fn () => app(Mensajeria::class)->listar(NEG_TITULAR_7, $solicitud, null, 50)))->toBe('solicitud_ajena:404');

    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, (int) DB::table('neg_ofertas')->where('solicitud_id', $solicitud)->value('id'));

    $adjudicada = SolicitudServicio::query()->findOrFail($solicitud);
    app(CompletarListadoDeSolicitudes::class)->soloContactos($adjudicada);
    $servicio = app(LecturaServiciosDelProveedor::class)->delProveedor(7, [])[0];

    expect($adjudicada->getAttributes()['contactos_del_operador'][0]['telefono'])->toBe('+59176000002')
        ->and($servicio->contactosDeReferencia[0]['telefono'])->toBe('+59176000001');
});

test('los contactos de referencia solo se leen donde la regla de visibilidad lo permite', function () {
    $lectores = collect(File::allFiles(app_path()))
        ->filter(fn ($archivo): bool => str_contains($archivo->getContents(), 'LecturaContactosDeReferencia'))
        ->map(fn ($archivo): string => $archivo->getFilename())->sort()->values()->all();

    expect($lectores)->toEqualCanonicalizing([
        'CompletarListadoDeSolicitudes.php',
        'LecturaContactosDeReferencia.php',
        'LecturaContactosDeReferenciaEloquent.php',
        'LecturaServiciosDelProveedorEloquent.php',
        // Las dos fichas del panel (la oficina los ve sin plazo).
        'ClientesController.php',
        'OperadoresController.php',
        'SeguridadServiceProvider.php',
    ]);
});

// Cuentas sancionadas (ADR 0058): suspendidas, dadas de baja o con restricción vigente.

dataset('sanciones del proveedor', [
    'restricción del titular' => [fn () => negSuspender(NEG_TITULAR_7)],
    'restricción del operador del equipo' => [fn () => negSuspender(NEG_OPERADOR_7)],
    'proveedor suspendido' => [fn () => negProveedorEn('suspendido')],
    'proveedor de baja' => [fn () => negProveedorEn('baja')],
]);

dataset('sanciones del cliente', [
    'restricción' => [fn () => negSuspender(NEG_CLIENTE)],
    'cliente suspendido' => [fn () => negClienteEn('suspendido')],
    'cliente de baja' => [fn () => negClienteEn('baja')],
]);

test('el cliente no acepta ni contraoferta a un operador sancionado, pero sí puede rechazar', function (Closure $sancionar) {
    negMundo();
    $oferta = negOfertar(NEG_TITULAR_7, negAbierta(), 'contraoferta', '118');
    $sancionar();

    expect(negCodigo(fn () => app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id)))->toBe('otra_parte_no_disponible:409')
        ->and(negCodigo(fn () => app(Negociar::class)->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id, '120', null, null)))->toBe('otra_parte_no_disponible:409')
        ->and(app(Negociar::class)->rechazar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id)->estado)->toBe(EstadoOferta::Rechazada);
})->with('sanciones del proveedor');

test('el operador no acepta ni contraoferta la contraoferta de un cliente sancionado, pero sí puede rechazar', function (Closure $sancionar) {
    negMundo();
    $primera = negOfertar(NEG_TITULAR_7, negAbierta(), 'contraoferta', '118');
    [$contra] = app(Negociar::class)->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $primera->id, '110', null, null);
    $sancionar();

    expect(negCodigo(fn () => app(Negociar::class)->aceptar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $contra->id)))->toBe('otra_parte_no_disponible:409')
        ->and(negCodigo(fn () => app(Negociar::class)->contraofertar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $contra->id, '115', null, null)))->toBe('otra_parte_no_disponible:409')
        ->and(app(Negociar::class)->rechazar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $contra->id)->estado)->toBe(EstadoOferta::Rechazada);
})->with('sanciones del cliente');

test('las solicitudes de un cliente sancionado salen del mercado y de los avisos, sin cancelarse', function (Closure $sancionar) {
    negMundo();
    $solicitud = negAbierta();
    $negociada = negAbierta('130');
    negOfertar(NEG_TITULAR_7, $negociada);
    $para = new SolicitudParaAviso('80', Ubicaciones::DEPARTAMENTO, 'herbicida', false);
    expect(app(DestinatariosDeNuevaSolicitud::class)->ordenados($para, NEG_CLIENTE))->not->toBe([]);

    $sancionar();
    $mercado = app(MercadoDeSolicitudes::class);

    expect($mercado->listar(NEG_TITULAR_7, [])['items'])->toBe([])
        ->and(negCodigo(fn () => $mercado->detalle(NEG_TITULAR_8, $solicitud)))->toBe('solicitud_ajena:404')
        ->and($mercado->detalle(NEG_TITULAR_7, $negociada)['id'])->toBe($negociada)
        ->and(negCodigo(fn () => negOfertar(NEG_TITULAR_8, $solicitud)))->toBe('solicitud_ajena:404')
        ->and(app(DestinatariosDeNuevaSolicitud::class)->ordenados($para, NEG_CLIENTE))->toBe([])
        ->and(negEstado($solicitud))->toBe('abierta');

    DB::table('cal_restriccion_resoluciones')->delete();
    negClienteEn('aprobado');

    expect($mercado->listar(NEG_TITULAR_7, [])['items'])->toHaveCount(2)
        ->and(app(DestinatariosDeNuevaSolicitud::class)->ordenados($para, NEG_CLIENTE))->not->toBe([]);
})->with('sanciones del cliente');

test('un cliente sancionado no cambia el precio propuesto', function (Closure $sancionar, string $excepcion) {
    negMundo();
    $solicitud = negAbierta();
    $sancionar();

    expect(fn () => app(CambiarPrecioPropuesto::class)->ejecutar(NEG_CLIENTE, $solicitud, '140'))->toThrow($excepcion);
})->with([
    'restricción' => [fn () => negSuspender(NEG_CLIENTE), CuentaRestringida::class],
    'suspendido' => [fn () => negClienteEn('suspendido'), CuentaNoAprobada::class],
    'de baja' => [fn () => negClienteEn('baja'), CuentaNoAprobada::class],
]);

test('con restricción vigente no se mueve una solicitud publicada: ni editar ni republicar; los borradores sí se editan y cancelar sigue', function () {
    negMundo();
    $publicada = negAbierta();
    $cancelada = negAbierta('130');
    app(CancelarSolicitud::class)->porCliente(NEG_CLIENTE, $cancelada, 'Cambié de idea');
    [$borrador] = app(CrearSolicitud::class)->ejecutar(NEG_CLIENTE, [
        'uuid_cliente' => (string) Str::uuid(), 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '50',
        'producto_indicado' => 'Glifosato', 'precio_ha_propuesto' => '100',
    ]);
    negSuspender(NEG_CLIENTE);

    $restringida = function (callable $accion): ?string {
        try {
            $accion();
        } catch (CuentaRestringida $excepcion) {
            return $excepcion->cuerpo()['codigo'];
        }

        return null;
    };
    $editar = fn (int $id, array $datos) => app(EditarSolicitud::class)->ejecutar(NEG_CLIENTE, $id, $datos);

    foreach ([
        ['precio_ha_propuesto' => '150'],
        ['hectareas_solicitadas' => '60'],
        ['amplia_a_otros_departamentos' => true],
        ['urgente' => true, 'fecha_limite' => '2026-12-22'],
        ['observaciones' => 'otra'],
    ] as $cambio) {
        expect($restringida(fn () => $editar($publicada, $cambio)))->toBe('cuenta_restringida');
    }

    expect($editar($borrador->id, ['observaciones' => 'otra'])->observaciones)->toBe('otra')
        ->and($restringida(fn () => app(RepublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $cancelada)))->toBe('cuenta_restringida')
        ->and(DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $cancelada)->value('estado'))->toBe('borrador');

    app(CancelarSolicitud::class)->porCliente(NEG_CLIENTE, $publicada, 'Ya no lo necesito');
    expect(negEstado($publicada))->toBe('cancelada');

    // Levantada la sanción, el mismo reintento publica la copia que quedó.
    DB::table('cal_restriccion_resoluciones')->delete();
    [$copia] = app(RepublicarSolicitud::class)->ejecutar(NEG_CLIENTE, $cancelada);
    expect(negEstado($copia->id))->toBe('abierta');
});

function negOperadorEn(string $estado): void
{
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, NEG_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado'),
            8 => new DatosProveedor(8, NEG_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, NEG_OPERADOR_7, 'Operador Siete', $estado)],
    ));
}

/** Dos negociaciones del proveedor 7: en una le toca responder al proveedor y la otra es una solicitud sin ofertar. */
function negTurnoDelProveedor(): array
{
    $primera = negOfertar(NEG_TITULAR_7, negAbierta(), 'contraoferta', '118');
    [$contra] = app(Negociar::class)->contraofertar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $primera->id, '110', null, null);

    return [$contra->id, negAbierta('130')];
}

test('la restricción de una cuenta del proveedor frena a la otra: no oferta, contraoferta ni acepta', function (int $restringida, int $actua) {
    negMundo();
    [$contra, $otra] = negTurnoDelProveedor();
    negSuspender($restringida);
    $negociar = app(Negociar::class);
    // El operador restringido deja su equipo fuera; el titular restringido deja fuera al proveedor entero.
    $alOfertar = $restringida === NEG_OPERADOR_7 ? 'equipo_no_apto:422' : 'proveedor_no_habilitado:403';

    expect(negCodigo(fn () => negOfertar($actua, $otra)))->toBe($alOfertar)
        ->and(negCodigo(fn () => $negociar->contraofertar(Negociar::LADO_PROVEEDOR, $actua, $contra, '115', null, null)))->toBe('proveedor_no_habilitado:403')
        ->and(negCodigo(fn () => $negociar->aceptar(Negociar::LADO_PROVEEDOR, $actua, $contra)))->toBe('proveedor_no_habilitado:403')
        ->and($negociar->rechazar(Negociar::LADO_PROVEEDOR, $actua, $contra)->estado)->toBe(EstadoOferta::Rechazada);
})->with([
    'titular restringido, actúa su operador' => [NEG_TITULAR_7, NEG_OPERADOR_7],
    'operador restringido, actúa el titular' => [NEG_OPERADOR_7, NEG_TITULAR_7],
]);

test('el operador suspendido o de baja no oferta, contraoferta ni acepta, y nadie lo hace con su equipo', function (string $estado) {
    negMundo();
    [$contra, $otra] = negTurnoDelProveedor();
    negOperadorEn($estado);
    $negociar = app(Negociar::class);

    foreach ([
        fn () => negOfertar(NEG_OPERADOR_7, $otra),
        fn () => $negociar->contraofertar(Negociar::LADO_PROVEEDOR, NEG_OPERADOR_7, $contra, '115', null, null),
        fn () => $negociar->aceptar(Negociar::LADO_PROVEEDOR, NEG_OPERADOR_7, $contra),
    ] as $accion) {
        expect(negCompuerta($accion))->toBe(['codigo' => 'cuenta_no_aprobada', 'estado' => $estado]);
    }

    expect(negCodigo(fn () => negOfertar(NEG_TITULAR_7, $otra)))->toBe('equipo_no_apto:422')
        ->and(negCodigo(fn () => $negociar->contraofertar(Negociar::LADO_PROVEEDOR, NEG_TITULAR_7, $contra, '115', null, null)))->toBe('proveedor_no_habilitado:403');
})->with(['suspendido', 'baja']);

test('un cliente restringido no toca la propiedad ni las fotos de una solicitud publicada; las demás sí', function () {
    negMundo();
    Storage::fake('local');
    negAbierta();
    $terrenos = app(GestionarTerrenos::class);
    $fotos = app(GestionarFotosDeTerreno::class);
    $foto = $fotos->subir(NEG_CLIENTE, 1, UploadedFile::fake()->image('a.jpg'), null);
    $libre = $terrenos->crear(NEG_CLIENTE, ['nombre' => 'Lote Sur', 'hectareas' => '10', 'cultivo' => 'Soya']);
    negSuspender(NEG_CLIENTE);

    expect(fn () => $terrenos->actualizar(NEG_CLIENTE, 1, ['nombre' => 'Otro']))->toThrow(CuentaRestringida::class)
        ->and(fn () => $fotos->subir(NEG_CLIENTE, 1, UploadedFile::fake()->image('b.jpg'), null))->toThrow(CuentaRestringida::class)
        ->and(fn () => $fotos->borrar(NEG_CLIENTE, 1, $foto->id))->toThrow(CuentaRestringida::class)
        ->and($terrenos->actualizar(NEG_CLIENTE, $libre->id, ['nombre' => 'Lote Sur 2'])->nombre)->toBe('Lote Sur 2');

    $suya = $fotos->subir(NEG_CLIENTE, $libre->id, UploadedFile::fake()->image('c.jpg'), null);
    $fotos->borrar(NEG_CLIENTE, $libre->id, $suya->id);
});

test('en un trabajo ya adjudicado las dos partes sancionadas siguen conversando', function () {
    negMundo();
    [$solicitud] = negAdjudicada();
    negSuspender(NEG_CLIENTE);
    negSuspender(NEG_TITULAR_7);
    negClienteEn('suspendido');

    $chat = app(Mensajeria::class);
    $chat->enviar(NEG_CLIENTE, $solicitud, (string) Str::uuid(), 'Llego a las 7');
    $chat->enviar(NEG_TITULAR_7, $solicitud, (string) Str::uuid(), 'De acuerdo');

    expect(DB::table('neg_mensajes')->where('solicitud_id', $solicitud)->whereIn('texto', ['Llego a las 7', 'De acuerdo'])->count())->toBe(2);
});

/** Un trabajo adjudicado con un contacto de referencia en cada parte; devuelve el id de la solicitud. */
function negConContactos(): int
{
    negMundo();
    Esquema::migrar(['create_sec_usuarios_table', 'create_cal_calificaciones_table', 'create_rcl_reclamos_table']);
    $usuarioDelProveedor = (int) app(LecturaProveedores::class)->proveedor(7)->usuarioTitularId;
    foreach ([NEG_CLIENTE => '+59176000001', $usuarioDelProveedor => '+59176000002'] as $usuarioId => $telefono) {
        app(GestionarContactosDeReferencia::class)->agregar($usuarioId, ['nombre' => 'Referencia', 'telefono' => $telefono]);
    }

    return negAdjudicada()[0];
}

/** @return array{0: int, 1: int} cuántos contactos ve el cliente y cuántos el proveedor. */
function negContactosVisibles(int $solicitudId): array
{
    $delCliente = SolicitudServicio::query()->findOrFail($solicitudId);
    app(CompletarListadoDeSolicitudes::class)->soloContactos($delCliente);
    $servicio = app(LecturaServiciosDelProveedor::class)->delProveedor(7, [])[0];

    // El teléfono principal no tiene plazo.
    expect($servicio->contacto['telefono'])->not->toBeEmpty();

    return [count($delCliente->getAttributes()['contactos_del_operador']), count($servicio->contactosDeReferencia)];
}

function negReclamo(int $solicitudId, string $estado, Carbon $resueltoEn): void
{
    DB::table('rcl_reclamos')->insert([
        'solicitud_id' => $solicitudId, 'cliente_id' => 1, 'cliente_usuario_id' => NEG_CLIENTE, 'abierta_por_rol' => 'cliente',
        'abierta_por_usuario_id' => NEG_CLIENTE, 'motivo' => 'acceso_negado', 'detalle' => 'x', 'monto_en_reclamo' => '1.00',
        'estado' => $estado, 'created_at' => $resueltoEn, 'updated_at' => $resueltoEn,
    ]);
}

test('los contactos de referencia se ven hasta 30 días después de cerrar el trabajo, en las dos direcciones', function (array $columnas, int $dias, int $visibles) {
    $solicitud = negConContactos();
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(array_map(
        fn ($valor) => $valor === 'fecha' ? Carbon::now()->subDays($dias) : $valor,
        $columnas,
    ));

    expect(negContactosVisibles($solicitud))->toBe([$visibles, $visibles]);
})->with([
    'terminado hace 29 días' => [['estado' => 'finalizada', 'finalizada_en' => 'fecha'], 29, 1],
    'terminado hace 31 días' => [['estado' => 'finalizada', 'finalizada_en' => 'fecha'], 31, 0],
    'rescindido hace 29 días' => [['estado' => 'cancelada', 'rescindida_por' => 'cliente', 'rescindida_en' => 'fecha'], 29, 1],
    'rescindido hace 31 días' => [['estado' => 'cancelada', 'rescindida_por' => 'cliente', 'rescindida_en' => 'fecha'], 31, 0],
    'en curso desde hace mucho' => [['estado' => 'en_ejecucion'], 200, 1],
    'terminado sin ninguna fecha' => [['estado' => 'finalizada', 'finalizada_en' => null], 0, 0],
]);

test('con un reclamo, el plazo se cuenta desde que se resuelve', function () {
    $solicitud = negConContactos();
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['estado' => 'en_reclamo', 'finalizada_en' => Carbon::now()->subDays(90)]);
    negReclamo($solicitud, 'en_revision', Carbon::now()->subDays(80));

    expect(negContactosVisibles($solicitud))->toBe([1, 1]);

    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['estado' => 'finalizada']);
    DB::table('rcl_reclamos')->update(['estado' => 'resuelta', 'updated_at' => Carbon::now()->subDays(29)]);
    expect(negContactosVisibles($solicitud))->toBe([1, 1]);

    DB::table('rcl_reclamos')->update(['updated_at' => Carbon::now()->subDays(31)]);
    expect(negContactosVisibles($solicitud))->toBe([0, 0]);
});

test('saber qué trabajos vencieron no hace una consulta por trabajo', function () {
    $solicitud = negConContactos();
    DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['estado' => 'finalizada', 'finalizada_en' => null]);
    $una = SolicitudServicio::query()->findOrFail($solicitud);
    $muchas = collect(range(1, 5))->map(function (int $id) use ($una): SolicitudServicio {
        $copia = clone $una;
        $copia->id = 1000 + $id;

        return $copia;
    });

    DB::flushQueryLog();
    DB::enableQueryLog();
    app(VisibilidadDeContactosDeReferencia::class)->vencidas($muchas);
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($consultas)->toBe(3);
});

// ADR 0115: en un `tercero` el cliente ve a quien opera, nunca el teléfono, los contactos ni la foto del titular.
test('en un tercero el cliente recibe los datos del operador y ninguno de la persona titular', function () {
    negMundo();
    Esquema::migrar(['create_sec_usuarios_table', 'create_cal_calificaciones_table']);
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [7 => new DatosProveedor(7, NEG_TITULAR_7, 'tercero', 'Persona Titular', 'aprobado', telefono: '+59176000777')],
        [71 => new DatosOperador(71, 7, NEG_OPERADOR_7, 'Persona Operadora', 'aprobado', telefono: '+59176000888')],
    ));
    app()->instance(FotosDePerfil::class, new class implements FotosDePerfil
    {
        public function urlDe(int $usuarioId): ?string
        {
            return "/foto/{$usuarioId}";
        }
    });
    foreach ([NEG_TITULAR_7 => '+59176000701', NEG_OPERADOR_7 => '+59176000711'] as $usuarioId => $telefono) {
        app(GestionarContactosDeReferencia::class)->agregar($usuarioId, ['nombre' => "Referencia {$telefono}", 'telefono' => $telefono]);
    }

    $solicitud = negAbierta();
    $oferta = negOfertar(NEG_TITULAR_7, $solicitud, 'contraoferta', '118');
    $ofertas = app(ConsultarOfertas::class)->delCliente(NEG_CLIENTE, $solicitud);
    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id);

    $fila = SolicitudServicio::query()->findOrFail($solicitud);
    app(CompletarListadoDeSolicitudes::class)->ejecutar([$fila]);
    $listado = $fila->getAttributes();

    expect($listado['oferta_adjudicada']['proveedor_nombre'])->toBe('Persona Operadora')
        ->and($listado['oferta_adjudicada']['proveedor_telefono'])->toBe('+59176000888')
        ->and(array_column($listado['contactos_del_operador'], 'telefono'))->toBe(['+59176000711'])
        ->and(json_encode([$ofertas, $listado]))->not->toContain('Persona Titular')->not->toContain('76000777')
        ->not->toContain('76000701')->not->toContain('/foto/'.NEG_TITULAR_7);
});

/*
 * Solicitudes preferentes (ADR 0120). El proveedor 7 es del equipo (cuentas 701 y 711) y el 8 es independiente (702). La solicitud
 * (80 ha en la provincia del catálogo) cumple dos criterios.
 */
function negEquipo(string $disponibilidad = 'disponible', bool $encendida = true, int $operador = NEG_OPERADOR_7): void
{
    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, NEG_TITULAR_7, 'independiente', 'Proveedor Siete', 'aprobado', disponibilidad: $disponibilidad, esDeAgrocom: true),
            8 => new DatosProveedor(8, NEG_TITULAR_8, 'tercero', 'Proveedor Ocho', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, $operador, 'Operador Siete', 'aprobado', disponibilidad: $disponibilidad)],
    ));
    config([
        'negociacion.preferentes.encendida' => $encendida ? '1' : '0',
        'negociacion.preferentes.criterios_exigidos' => 2,
        'negociacion.preferentes.hectareas_minimas' => '80',
        'negociacion.preferentes.provincias' => json_encode([Ubicaciones::PROVINCIA]),
    ]);
}

function negAvisar(int $solicitud): void
{
    app(OleadasDeAvisos::class)->abrirCiclo(new SolicitudAbierta($solicitud, 1, NEG_CLIENTE, '80.0000', '125.0000', 'herbicida', Ubicaciones::DEPARTAMENTO));
}

/** @return list<int> */
function negAvisados(int $solicitud): array
{
    return DB::table('neg_solicitud_avisos')->where('solicitud_id', $solicitud)->orderBy('usuario_id')->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all();
}

/** @return array{lista: int, detalle: string, oferta: string} lo que ve y puede el independiente. */
function negIndependiente(int $solicitud): array
{
    return [
        'lista' => count(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_8, [])['items']),
        'detalle' => negCodigo(fn () => app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_8, $solicitud)),
        'oferta' => negCodigo(fn () => negOfertar(NEG_TITULAR_8, $solicitud)),
    ];
}

const NEG_OCULTA = ['lista' => 0, 'detalle' => 'solicitud_ajena:404', 'oferta' => 'solicitud_ajena:404'];
const NEG_VISIBLE = ['lista' => 1, 'detalle' => 'sin_error', 'oferta' => 'sin_error'];

test('preferente: cada criterio cuenta por separado, un nulo no cumple y lo no configurado no cuenta', function (ReglaDePreferente $regla, array $datos, bool $esperado) {
    expect($regla->esPreferente(...$datos))->toBe($esperado);
})->with([
    'hectáreas iguales al mínimo' => [new ReglaDePreferente(1, hectareasMinimas: '80'), ['80.0000', null, null, null], true],
    'hectáreas por debajo' => [new ReglaDePreferente(1, hectareasMinimas: '80'), ['79.9999', null, null, null], false],
    'sin hectáreas' => [new ReglaDePreferente(1, hectareasMinimas: '80'), [null, null, null, null], false],
    'limpieza' => [new ReglaDePreferente(1, limpiezas: ['limpio']), [null, 'limpio', null, null], true],
    'limpieza nula' => [new ReglaDePreferente(1, limpiezas: ['limpio']), ['500', null, 'Soya', '0701'], false],
    'cultivo sin mayúsculas ni espacios' => [new ReglaDePreferente(1, cultivos: ['Caña de azúcar']), [null, null, '  CAÑA  de  Azúcar ', null], true],
    'cultivo nulo' => [new ReglaDePreferente(1, cultivos: ['Soya']), ['500', 'limpio', null, '0701'], false],
    'provincia' => [new ReglaDePreferente(1, provincias: ['0701']), [null, null, null, '0701'], true],
    'provincia nula' => [new ReglaDePreferente(1, provincias: ['0701']), ['500', 'limpio', 'Soya', null], false],
    'faltan criterios configurados' => [new ReglaDePreferente(3, hectareasMinimas: '1', provincias: ['0701']), ['500', 'limpio', 'Soya', '0701'], false],
    'tres de cuatro' => [new ReglaDePreferente(3, '1', ['limpio'], ['Soya'], ['0701']), ['500', 'limpio', 'Soya', '0999'], true],
]);

test('reserva apagada: se avisa y se ve como siempre, sin registrar nada', function () {
    negMundo();
    negEquipo(encendida: false);
    $solicitud = negAbierta();
    negAvisar($solicitud);

    expect(negAvisados($solicitud))->toBe([NEG_TITULAR_7, NEG_TITULAR_8, NEG_OPERADOR_7])
        ->and(DB::table('neg_reservas')->count())->toBe(0)
        ->and(negIndependiente($solicitud))->toBe(NEG_VISIBLE);
});

test('mientras dura la reserva solo el equipo la recibe, la ve y oferta; a los 30 minutos se abre aunque el programador se atrase', function () {
    negMundo();
    negEquipo();
    $solicitud = negAbierta();
    $publicada = DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->value('publicada_en');
    negAvisar($solicitud);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:29:00'));
    app(OleadasDeAvisos::class)->avanzar();

    expect(negAvisados($solicitud))->toBe([NEG_TITULAR_7, NEG_OPERADOR_7])
        ->and(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_7, [])['items'])->toHaveCount(1)
        ->and(negIndependiente($solicitud))->toBe(NEG_OCULTA)
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->value('publicada_en'))->toBe($publicada);

    // Cambiar la configuración no altera la que está en curso.
    config(['negociacion.preferentes.encendida' => '0', 'negociacion.preferentes.minutos' => 5]);
    expect(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_8, [])['items'])->toHaveCount(0);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:30:00'));
    expect(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_8, [])['items'])->toHaveCount(1);

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:31:00'));
    expect(app(OleadasDeAvisos::class)->avanzar()['anillos'])->toBe(1)
        ->and(app(OleadasDeAvisos::class)->avanzar()['anillos'])->toBe(0)
        ->and(negAvisados($solicitud))->toBe([NEG_TITULAR_7, NEG_TITULAR_8, NEG_OPERADOR_7])
        ->and(DB::table('neg_reservas')->value('motivo_liberacion'))->toBe('vencida')
        ->and(negIndependiente($solicitud))->toBe(NEG_VISIBLE);
});

test('si todo el equipo la omite, se abre y el anillo siguiente sale enseguida', function () {
    negMundo();
    negEquipo();
    $solicitud = negAbierta();
    negAvisar($solicitud);

    app(RegistroDeAvisos::class)->omitir(NEG_TITULAR_7, $solicitud);
    app(OleadasDeAvisos::class)->revisarReserva($solicitud);
    expect(negAvisados($solicitud))->toBe([NEG_TITULAR_7, NEG_OPERADOR_7]);

    app(RegistroDeAvisos::class)->omitir(NEG_OPERADOR_7, $solicitud);
    app(OleadasDeAvisos::class)->revisarReserva($solicitud);

    expect(negAvisados($solicitud))->toBe([NEG_TITULAR_7, NEG_TITULAR_8, NEG_OPERADOR_7])
        ->and(DB::table('neg_reservas')->value('motivo_liberacion'))->toBe('omitida')
        ->and(negIndependiente($solicitud))->toBe(NEG_VISIBLE);
});

test('se abre si el equipo ya no puede tomarla o si el cliente la marca urgente', function (string $caso, string $motivo) {
    negMundo();
    negEquipo();
    $solicitud = negAbierta();
    negAvisar($solicitud);

    if ($caso === 'ocupado') {
        negEquipo('ocupado');
    } else {
        DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['urgente' => true]);
    }
    app(OleadasDeAvisos::class)->revisarReserva($solicitud);

    expect(DB::table('neg_reservas')->value('motivo_liberacion'))->toBe($motivo)
        ->and(negAvisados($solicitud))->toContain(NEG_TITULAR_8)
        ->and(negIndependiente($solicitud))->toBe(NEG_VISIBLE);
})->with([['ocupado', 'sin_equipo'], ['urgente', 'urgente']]);

test('no se reserva una urgente, una relanzada ni una sin nadie del equipo que pueda tomarla', function (string $caso) {
    negMundo();
    negEquipo($caso === 'equipo ocupado' ? 'ocupado' : 'disponible');
    $solicitud = negAbierta();

    if ($caso === 'urgente') {
        DB::table('sol_solicitudes_servicio')->where('id', $solicitud)->update(['urgente' => true]);
    }
    if ($caso === 'relanzada') {
        app(RegistroDeAvisos::class)->registrar($solicitud, [NEG_TITULAR_8]);
    }
    if ($caso === 'equipo con otro trabajo') {
        // Un trabajo en marcha sin fecha no deja tomar ningún otro (ADR 0118).
        // La cuenta del equipo es la de quien opera.
        negEquipo(operador: NEG_TITULAR_7);
        $otra = negAbierta();
        DB::table('sol_solicitudes_servicio')->where('id', $otra)->update(['estado' => 'adjudicada', 'equipo_id' => 70, 'proveedor_id' => 7, 'ventana_desde' => null, 'ventana_hasta' => null]);
    }
    negAvisar($solicitud);

    expect(DB::table('neg_reservas')->count())->toBe(0)
        ->and(negAvisados($solicitud))->toContain(NEG_TITULAR_8);
})->with(['urgente', 'relanzada', 'equipo ocupado', 'equipo con otro trabajo']);

test('quien ya negociaba la sigue viendo durante la reserva, y el cliente puede cerrar trato', function () {
    negMundo();
    negEquipo(encendida: false);
    $solicitud = negAbierta();
    negOfertar(NEG_TITULAR_8, $solicitud);
    config(['negociacion.preferentes.encendida' => '1']);
    negAvisar($solicitud);

    expect(DB::table('neg_reservas')->count())->toBe(1)
        ->and(app(MercadoDeSolicitudes::class)->listar(NEG_TITULAR_8, [])['items'])->toHaveCount(1)
        ->and(negCodigo(fn () => app(MercadoDeSolicitudes::class)->detalle(NEG_TITULAR_8, $solicitud)))->toBe('sin_error');

    $oferta = negOfertar(NEG_TITULAR_7, $solicitud);
    expect(negCodigo(fn () => app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, NEG_CLIENTE, $oferta->id)))->toBe('sin_error');
});
