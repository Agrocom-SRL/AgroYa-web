<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Negociacion\Contratos\Eventos\MensajeDelChatCreado;
use App\Dominios\Negociacion\Infraestructura\Broadcast\MensajeNuevo;
use App\Dominios\Negociacion\Infraestructura\Broadcast\SolicitudCambio;
use Throwable;

/**
 * Traduce los hechos de la negociación a eventos de broadcasting. Publicar es secundario: un fallo del
 * broadcaster (Reverb caído, cola sync) se reporta y nunca rompe el caso de uso ni la respuesta de la API.
 */
final class DifundirEnVivo
{
    public function alCambiarLaSolicitud(EstadoDeSolicitudCambio $hecho): void
    {
        $this->difundir(fn () => event(new SolicitudCambio($hecho->solicitudId, $hecho->tipo, $hecho->estado, $hecho->rescindida, $hecho->usuarios, $hecho->ocurridoEn)));
    }

    public function alCrearseUnMensaje(MensajeDelChatCreado $hecho): void
    {
        $this->difundir(fn () => event(new MensajeNuevo($hecho->solicitudId, $hecho->proveedorId, $hecho->mensaje)));
    }

    private function difundir(callable $emitir): void
    {
        try {
            $emitir();
        } catch (Throwable $excepcion) {
            report($excepcion);
        }
    }
}
