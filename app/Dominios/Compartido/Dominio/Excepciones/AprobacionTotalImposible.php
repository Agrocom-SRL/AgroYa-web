<?php

namespace App\Dominios\Compartido\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;
use Throwable;

/** «Aprobar todo» no puede dejar aprobado todo lo de la cuenta (ADR 0103): no se aplica nada y el mensaje dice qué lo impide. */
final class AprobacionTotalImposible extends RuntimeException
{
    public static function por(string $causa, ?Throwable $previa = null): self
    {
        return new self(Texto::de('aprobacion.total.errores.imposible', ['causa' => $causa]), 0, $previa);
    }

    /** Lo pendiente cambió desde que el administrador vio la confirmación. */
    public static function cambio(): self
    {
        return new self(Texto::de('aprobacion.total.errores.cambio'));
    }
}
