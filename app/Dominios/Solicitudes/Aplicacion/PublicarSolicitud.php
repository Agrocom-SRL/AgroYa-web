<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\Excepciones\CuentaEnEspera;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaNoAprobada;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use App\Dominios\Compartido\Dominio\MontoDelServicio;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Abre una solicitud al mercado (`POST /solicitudes/{id}/publicar`,
 * `negociacion-contrato.md` §1): `borrador` pasa a `abierta`. La solicitud no vence
 * sola: sigue en el mercado hasta que se adjudica o el cliente la cancela. Guardas:
 * precio por hectárea propuesto y dentro del tope de sanidad, hectáreas que no superan
 * las del terreno, terreno con departamento y provincia coherentes entre sí (se
 * congelan en la solicitud, ADR 0045 punto 3), fecha deseada (opcional) no pasada ni
 * más allá de la anticipación máxima, y cuenta con teléfono. El aviso a los
 * operadores lo da la negociación al escuchar {@see SolicitudAbierta}.
 */
final class PublicarSolicitud
{
    public function __construct(
        private readonly ClienteDeLaCuenta $clientes,
        private readonly ObtenerSolicitudDelCliente $solicitudes,
        private readonly MaquinaEstadosSolicitud $estados,
        private readonly LecturaUbicaciones $ubicaciones,
        private readonly CuentasVigentes $cuentas,
    ) {}

    /**
     * @param  int|null  $proveedorExcluidoId  proveedor que no recibe el aviso (el que rescindió la solicitud origen de una republicación).
     *
     * @throws SolicitudInvalida
     * @throws CuentaNoAprobada si el cliente todavía no está aprobado.
     * @throws CuentaEnEspera si un administrador puso la cuenta «en espera».
     * @throws CuentaRestringida `403 cuenta_restringida` con una restricción vigente (ADR 0058).
     * @throws TransicionSolicitudNoPermitida
     */
    public function ejecutar(int $usuarioId, int $solicitudId, ?int $proveedorExcluidoId = null): SolicitudServicio
    {
        // La fila de la cuenta, antes que nada: un veto o una eliminación a la vez esperan o la encuentran rechazada (ADR 0116).
        return DB::transaction(function () use ($usuarioId, $solicitudId, $proveedorExcluidoId): SolicitudServicio {
            $this->cuentas->bloquear([$usuarioId]);

            return $this->publicar($usuarioId, $solicitudId, $proveedorExcluidoId);
        });
    }

    private function publicar(int $usuarioId, int $solicitudId, ?int $proveedorExcluidoId = null): SolicitudServicio
    {
        // Solo un cliente aprobado publica (ADR 0046, punto 12): `403 cuenta_no_aprobada` con su estado.
        $cliente = $this->clientes->aprobado($usuarioId);

        // Un administrador la puso «en espera» (ADR 0066): no publica solicitudes nuevas; lo que ya tiene en curso sigue.
        $this->clientes->exigirSinEspera($cliente);

        if (trim((string) $cliente->telefono) === '') {
            throw SolicitudInvalida::sinTelefono();
        }

        $solicitud = $this->solicitudes->ejecutar($usuarioId, $solicitudId);

        $this->validarPrecio($solicitud->precio_ha_propuesto);

        if (BigDecimal::of($solicitud->hectareas_solicitadas)->isGreaterThan(BigDecimal::of($solicitud->terreno->hectareas))) {
            throw SolicitudInvalida::hectareasExcedenTerreno($solicitud->hectareas_solicitadas, $solicitud->terreno->hectareas);
        }

        self::validarVentanaDe($solicitud->ventana_hasta?->toDateString(), $solicitud->ventana_desde?->toDateString());

        $this->validarUbicacion($solicitud->terreno);

        // Una urgente que esperó en borrador se vuelve a medir contra hoy, como la fecha deseada.
        UrgenciaDeSolicitud::validar(
            $solicitud->urgente,
            $solicitud->fecha_limite?->toDateString(),
            $solicitud->motivo_urgencia?->value,
            $solicitud->ventana_desde?->toDateString(),
            $solicitud->ventana_hasta?->toDateString(),
        );

        // La limpieza se congela como la ubicación: lo que la solicitud no trae, sale del terreno de hoy.
        $condicionesDelTerreno = array_filter([
            'limpieza' => $solicitud->limpieza ?? $solicitud->terreno->limpieza,
        ], fn (mixed $valor): bool => $valor !== null);

        $abierta = $this->estados->transicionar($solicitud, EstadoSolicitud::Abierta, ActorSolicitud::Cliente, $usuarioId, null, [
            ...$condicionesDelTerreno,
            'publicada_en' => Carbon::now(),
            // La ubicación se congela al publicar: corregir el terreno después no cambia la solicitud.
            'departamento_codigo' => $solicitud->terreno->departamento_codigo,
            'provincia_codigo' => $solicitud->terreno->provincia_codigo,
            'municipio' => $solicitud->terreno->municipio,
            'monto_estimado' => MontoDelServicio::monto($solicitud->hectareas_solicitadas, (string) $solicitud->precio_ha_propuesto),
        ]);

        event(new SolicitudAbierta(
            $abierta->id,
            $abierta->cliente_id,
            $cliente->usuario_id,
            $abierta->hectareas_solicitadas,
            (string) $abierta->precio_ha_propuesto,
            $abierta->tipo_aplicacion->value,
            $abierta->departamento_codigo,
            proveedorExcluidoId: $proveedorExcluidoId,
            amplia: (bool) $abierta->amplia_a_otros_departamentos,
        ));

        return $abierta->load(['terreno', 'historial']);
    }

    /**
     * La fecha de hoy en la zona de negocio (`penalizaciones.zona_horaria`, America/La_Paz), como medianoche sin zona
     * para compararla con las fechas del contrato. `Carbon::today()` usa UTC y desde las 20:00 de Bolivia ya es mañana.
     */
    public static function hoyDeNegocio(): Carbon
    {
        $zona = (string) config('penalizaciones.zona_horaria', 'America/La_Paz');

        return Carbon::parse(Carbon::now($zona)->toDateString())->startOfDay();
    }

    /**
     * La fecha deseada es opcional y no vence nada: solo se pide que no haya pasado (nunca hacia atrás desde hoy,
     * regla del dueño) y que no caiga más allá de la anticipación máxima (`negociacion.anticipacion_maxima_dias`,
     * validación de sanidad). `$desde` es el inicio de la ventana (lo que el cliente percibe como «la fecha»); se
     * valida aparte porque puede estar vencido aunque `$hasta` todavía no lo esté.
     *
     * @throws SolicitudInvalida
     */
    public static function validarVentanaDe(?string $hasta, ?string $desde = null): void
    {
        if ($desde !== null && Carbon::parse($desde)->startOfDay()->lt(self::hoyDeNegocio())) {
            throw SolicitudInvalida::ventanaVencida('ventana_desde');
        }

        if ($hasta === null) {
            return;
        }

        $fecha = Carbon::parse($hasta)->startOfDay();

        if ($fecha->lt(self::hoyDeNegocio())) {
            throw SolicitudInvalida::ventanaVencida();
        }

        $maximo = (int) config('negociacion.anticipacion_maxima_dias', 365);

        if ($fecha->gt(self::hoyDeNegocio()->addDays($maximo))) {
            throw SolicitudInvalida::ventanaFueraDeRango($maximo);
        }
    }

    /**
     * Departamento y provincia obligatorios y coherentes entre sí (ADR 0045, punto 3).
     *
     * @throws SolicitudInvalida
     */
    private function validarUbicacion(Terreno $terreno): void
    {
        if ($terreno->departamento_codigo === null || $terreno->departamento_codigo === '') {
            throw SolicitudInvalida::terrenoSinDepartamento();
        }

        if ($terreno->provincia_codigo === null || $terreno->provincia_codigo === '') {
            throw SolicitudInvalida::terrenoSinProvincia();
        }

        if (! $this->ubicaciones->provinciaEsDelDepartamento($terreno->departamento_codigo, $terreno->provincia_codigo)) {
            throw SolicitudInvalida::provinciaNoEsDelDepartamento();
        }
    }

    /** @throws SolicitudInvalida */
    public static function validarPrecioDe(?string $precio): void
    {
        if ($precio === null || BigDecimal::of($precio)->isLessThanOrEqualTo(0)) {
            throw SolicitudInvalida::precioRequerido();
        }

        if (BigDecimal::of($precio)->isGreaterThan(BigDecimal::of((string) config('negociacion.precio_ha_maximo', '10000')))) {
            throw SolicitudInvalida::precioExcedeMaximo((string) config('negociacion.precio_ha_maximo', '10000'));
        }
    }

    private function validarPrecio(?string $precio): void
    {
        self::validarPrecioDe($precio);
    }
}
