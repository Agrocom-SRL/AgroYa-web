<?php

namespace App\Dominios\Solicitudes\Dominio\Excepciones;

use RuntimeException;

/** La propuesta (reprogramación o rescisión de mutuo acuerdo) no puede pasar de su estado actual al pedido. */
final class PropuestaNoPermitida extends RuntimeException
{
    public static function entre(string $desde, string $hacia): self
    {
        return new self("Una propuesta {$desde} no puede pasar a {$hacia}.");
    }
}
