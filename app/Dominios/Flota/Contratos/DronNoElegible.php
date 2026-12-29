<?php

namespace App\Dominios\Flota\Contratos;

use RuntimeException;

/** El dron elegido no sirve para ofertar: 404 si no es de la cuenta; 409 con el código de «elegir principal» si no. */
final class DronNoElegible extends RuntimeException
{
    public function __construct(string $mensaje, public readonly int $estatus, public readonly ?string $codigo = null)
    {
        parent::__construct($mensaje);
    }
}
