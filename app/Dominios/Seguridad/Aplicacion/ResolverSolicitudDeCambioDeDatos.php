<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\SolicitudDeCambioDeDatosResuelta;
use App\Dominios\Seguridad\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitudCambioDatos;
use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecSolicitudCambioDatos;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;

/**
 * Un administrador aprueba o rechaza una solicitud de cambio de datos (ADR 0088). Aprobar aplica los datos propuestos a la
 * persona; rechazar guarda el motivo que la persona ve. La transición la hace {@see MaquinaEstadosSolicitudCambioDatos}
 * con la fila bloqueada: una solicitud se resuelve una sola vez (`409 solicitud_resuelta`). No gasta ni devuelve la edición
 * única de la persona. Al resolver anuncia {@see SolicitudDeCambioDeDatosResuelta} (tras confirmar), que avisa a la persona.
 */
final class ResolverSolicitudDeCambioDeDatos
{
    public function __construct(
        private readonly AplicarDatosPersonales $aplicar,
        private readonly MaquinaEstadosSolicitudCambioDatos $maquina,
    ) {}

    /** @throws CambioDeDatosRechazado */
    public function aprobar(int $solicitudId, int $adminId): SecSolicitudCambioDatos
    {
        return DB::transaction(function () use ($solicitudId, $adminId): SecSolicitudCambioDatos {
            $solicitud = $this->pendiente($solicitudId, EstadoDeSolicitudDeCambio::Aprobada);
            $cuenta = SecUser::query()->findOrFail($solicitud->usuario_id);

            /** @var array{nombres?: string, apellidos?: string, documento_identidad?: array{tipo: string, numero: string}} $propuestos */
            $propuestos = $solicitud->datos_propuestos;
            $this->aplicar->ejecutar($cuenta, $propuestos, $adminId);

            $aprobada = $this->maquina->aprobar($solicitud, $adminId);
            event(new SolicitudDeCambioDeDatosResuelta($aprobada->id, $aprobada->usuario_id, true, null));

            return $aprobada;
        });
    }

    /** @throws CambioDeDatosRechazado */
    public function rechazar(int $solicitudId, int $adminId, string $motivo): SecSolicitudCambioDatos
    {
        return DB::transaction(function () use ($solicitudId, $adminId, $motivo): SecSolicitudCambioDatos {
            $solicitud = $this->pendiente($solicitudId, EstadoDeSolicitudDeCambio::Rechazada);

            $rechazada = $this->maquina->rechazar($solicitud, $adminId, trim($motivo));
            event(new SolicitudDeCambioDeDatosResuelta($rechazada->id, $rechazada->usuario_id, false, $rechazada->motivo_rechazo));

            return $rechazada;
        });
    }

    /** @throws CambioDeDatosRechazado */
    private function pendiente(int $solicitudId, EstadoDeSolicitudDeCambio $destino): SecSolicitudCambioDatos
    {
        $solicitud = SecSolicitudCambioDatos::query()->lockForUpdate()->findOrFail($solicitudId);
        $this->maquina->exigir($solicitud, $destino);

        return $solicitud;
    }
}
