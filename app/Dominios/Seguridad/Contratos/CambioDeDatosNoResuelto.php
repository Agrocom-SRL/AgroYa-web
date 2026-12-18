<?php

namespace App\Dominios\Seguridad\Contratos;

use RuntimeException;

/**
 * Una solicitud de cambio de datos no se pudo resolver (ADR 0088): ya estaba resuelta (409) o una regla de los datos ya no
 * se cumple. El mensaje viene en español, listo para mostrar.
 */
final class CambioDeDatosNoResuelto extends RuntimeException
{
    public function __construct(public readonly int $estadoHttp, string $mensaje)
    {
        parent::__construct($mensaje);
    }
}
