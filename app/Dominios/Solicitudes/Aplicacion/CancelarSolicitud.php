<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudCancelada;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;

/**
 * Cancela una solicitud con motivo (`POST /solicitudes/{id}/cancelar`,
 * especificación §10.1 y §8.1): la guarda quién la canceló y por qué. La
 * puede cancelar el cliente sobre lo suyo o un administrador desde el panel
 * (soporte). La penalidad por cancelar tarde la resuelve la política de
 * cancelación (ADR 0033), fuera de la app en la versión 1.
 */
final class CancelarSolicitud
{
    public function __construct(
        private readonly ObtenerSolicitudDelCliente $solicitudes,
        private readonly MaquinaEstadosSolicitud $estados,
    ) {}

    /**
     * @throws SolicitudInvalida
     * @throws EstadoNoPermiteAccion `usar_rescindir` si ya está adjudicada o en ejecución
     * @throws TransicionSolicitudNoPermitida
     */
    public function porCliente(int $usuarioId, int $solicitudId, string $motivo): SolicitudServicio
    {
        $solicitud = $this->solicitudes->ejecutar($usuarioId, $solicitudId);

        // Después de adjudicar la única salida es rescindir, con su penalización (ADR 0052).
        if ($solicitud->estado->admiteRescision()) {
            throw EstadoNoPermiteAccion::usarRescindir();
        }

        return $this->cancelar($solicitud, ActorSolicitud::Cliente, $usuarioId, $motivo)->load(['terreno', 'historial']);
    }

    /**
     * @throws SolicitudInvalida
     * @throws TransicionSolicitudNoPermitida
     */
    public function porAdministrador(int $actorUsuarioId, int $solicitudId, string $motivo): SolicitudServicio
    {
        $solicitud = SolicitudServicio::query()->findOrFail($solicitudId);

        return $this->cancelar($solicitud, ActorSolicitud::Administrador, $actorUsuarioId, $motivo);
    }

    private function cancelar(SolicitudServicio $solicitud, ActorSolicitud $quien, int $actorUsuarioId, string $motivo): SolicitudServicio
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw SolicitudInvalida::motivoRequerido();
        }

        $estadoPrevio = $solicitud->estado;

        // Un servicio en ejecución no se cancela con motivo: se rescinde (ADR 0052), con su penalización.
        if ($estadoPrevio === EstadoSolicitud::EnEjecucion) {
            throw TransicionSolicitudNoPermitida::entre($estadoPrevio, EstadoSolicitud::Cancelada);
        }

        $cancelada = $this->estados->transicionar(
            $solicitud,
            EstadoSolicitud::Cancelada,
            $quien,
            $actorUsuarioId,
            $motivo,
            ['motivo_cancelacion' => $motivo, 'cancelada_por' => $quien],
        );

        event(new SolicitudCancelada(
            $cancelada->id,
            $cancelada->cliente_id,
            $cancelada->proveedor_id,
            $estadoPrevio->value,
            $quien->value,
            $motivo,
        ));

        return $cancelada;
    }
}
