<?php

namespace App\Dominios\Negociacion\Contratos;

/**
 * Avisa por el tiempo real que la pantalla de una solicitud adjudicada cambió, a las dos partes del servicio
 * (el cliente dueño y las cuentas del proveedor adjudicado). Solo sincroniza: no crea aviso ni push.
 */
interface AnunciarCambioDeSolicitud
{
    /** Emite `EstadoDeSolicitudCambio` con el estado y la rescisión actuales de la solicitud; no hace nada si no existe. */
    public function anunciarALasPartes(string $tipo, int $solicitudId): void;
}
