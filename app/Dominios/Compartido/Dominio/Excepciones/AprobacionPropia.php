<?php

namespace App\Dominios\Compartido\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/** Separación de funciones: la cuenta dueña de un proveedor o un operador intenta aprobar su propia cuenta. */
final class AprobacionPropia extends RuntimeException
{
    public static function nueva(): self
    {
        return new self(Texto::de('aprobacion.errores.aprobacion_propia'));
    }
}
