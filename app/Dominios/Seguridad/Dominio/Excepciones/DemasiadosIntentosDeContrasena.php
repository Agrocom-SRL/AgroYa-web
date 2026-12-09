<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use RuntimeException;

/** La cuenta falló demasiadas veces la contraseña al editar sus datos; `$segundos` es la espera para reintentar. */
final class DemasiadosIntentosDeContrasena extends RuntimeException
{
    public function __construct(public readonly int $segundos)
    {
        parent::__construct('Demasiados intentos de contraseña.');
    }
}
