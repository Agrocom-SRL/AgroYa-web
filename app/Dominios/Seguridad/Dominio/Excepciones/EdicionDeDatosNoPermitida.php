<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use RuntimeException;

/** Un dato propio que la cuenta intentó cambiar no es editable ahora (p. ej. el nombre ya verificado con el documento). */
final class EdicionDeDatosNoPermitida extends RuntimeException
{
    /** @param  string  $campo  El campo del contrato que se rechazó. */
    public function __construct(public readonly string $campo, string $motivo)
    {
        parent::__construct($motivo);
    }
}
