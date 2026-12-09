<?php

namespace App\Dominios\Notificaciones\Infraestructura;

use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Notificaciones\Aplicacion\RetirarAvisosDeSolicitud;
use App\Dominios\Notificaciones\Infraestructura\Broadcast\AvisosDeSolicitudRetirados;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Oyente del estado de pantalla de la solicitud (ya despachado tras confirmar la transacción): si dejó de ser ofertable,
 * retira el aviso de «nueva solicitud» de la bandeja de todos y avisa en vivo a quienes lo tenían. Publicar es secundario.
 */
final class RetirarAvisosAlDejarDeSerOfertable
{
    public function __construct(private readonly RetirarAvisosDeSolicitud $retiro) {}

    public function handle(EstadoDeSolicitudCambio $hecho): void
    {
        $usuarios = $this->retiro->ejecutar($hecho->solicitudId, $hecho->estado);

        if ($usuarios === []) {
            return;
        }

        try {
            event(new AvisosDeSolicitudRetirados($hecho->solicitudId, $usuarios, Carbon::now('UTC')->toIso8601String()));
        } catch (Throwable $excepcion) {
            report($excepcion);
        }
    }
}
