<?php

namespace App\Dominios\Compartido\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * Separación de funciones: la cuenta dueña de un proveedor o un operador intenta aprobar su propia cuenta, o
 * quien registró un dron desde el panel intenta aprobarlo él mismo (para el dron sigue siendo `created_by`,
 * no la cuenta dueña — ADR 0062, enmienda 2026-12-21).
 */
final class AprobacionPropia extends RuntimeException
{
    public static function nueva(bool $esDron = false): self
    {
        return new self(Texto::de($esDron ? 'aprobacion.errores.aprobacion_propia_dron' : 'aprobacion.errores.aprobacion_propia'));
    }
}
