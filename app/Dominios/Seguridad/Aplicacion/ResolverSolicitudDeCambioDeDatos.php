<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecSolicitudCambioDatos;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;

/**
 * Un administrador aprueba o rechaza una solicitud de cambio de datos (ADR 0088). Aprobar aplica los datos propuestos a la
 * persona; rechazar guarda el motivo que la persona ve. La transición pasa por la tabla de {@see EstadoDeSolicitudDeCambio}
 * con la fila bloqueada: una solicitud se resuelve una sola vez (`409 solicitud_resuelta`). No gasta ni devuelve la edición
 * única de la persona.
 */
final class ResolverSolicitudDeCambioDeDatos
{
    public function __construct(private readonly AplicarDatosPersonales $aplicar) {}

    /** @throws CambioDeDatosRechazado */
    public function aprobar(int $solicitudId, int $adminId): SecSolicitudCambioDatos
    {
        return DB::transaction(function () use ($solicitudId, $adminId): SecSolicitudCambioDatos {
            $solicitud = $this->pendiente($solicitudId, EstadoDeSolicitudDeCambio::Aprobada);
            $cuenta = SecUser::query()->findOrFail($solicitud->usuario_id);

            /** @var array{nombres?: string, apellidos?: string, documento_identidad?: array{tipo: string, numero: string}} $propuestos */
            $propuestos = $solicitud->datos_propuestos;
            $this->aplicar->ejecutar($cuenta, $propuestos, $adminId);

            return $this->cerrar($solicitud, EstadoDeSolicitudDeCambio::Aprobada, $adminId, null);
        });
    }

    /** @throws CambioDeDatosRechazado */
    public function rechazar(int $solicitudId, int $adminId, string $motivo): SecSolicitudCambioDatos
    {
        return DB::transaction(function () use ($solicitudId, $adminId, $motivo): SecSolicitudCambioDatos {
            $solicitud = $this->pendiente($solicitudId, EstadoDeSolicitudDeCambio::Rechazada);

            return $this->cerrar($solicitud, EstadoDeSolicitudDeCambio::Rechazada, $adminId, trim($motivo));
        });
    }

    private function pendiente(int $solicitudId, EstadoDeSolicitudDeCambio $destino): SecSolicitudCambioDatos
    {
        $solicitud = SecSolicitudCambioDatos::query()->lockForUpdate()->findOrFail($solicitudId);

        if (! $solicitud->estado->puedePasarA($destino)) {
            throw CambioDeDatosRechazado::de('solicitud_resuelta', 409);
        }

        return $solicitud;
    }

    private function cerrar(SecSolicitudCambioDatos $solicitud, EstadoDeSolicitudDeCambio $estado, int $adminId, ?string $motivo): SecSolicitudCambioDatos
    {
        $solicitud->estado = $estado;
        $solicitud->motivo_rechazo = $motivo;
        $solicitud->resuelta_por = $adminId;
        $solicitud->resuelta_en = now();
        $solicitud->updated_by = $adminId;
        $solicitud->save();

        return $solicitud;
    }
}
