<?php

namespace App\Dominios\Solicitudes\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/** Una operación sobre el catálogo de cultivos que sus reglas no permiten. */
final class CultivoInvalido extends RuntimeException
{
    private function __construct(string $mensaje, public readonly ?string $campo = null)
    {
        parent::__construct($mensaje);
    }

    public static function nombreRepetido(): self
    {
        return new self(Texto::de('solicitudes.cultivos.errores.nombre_repetido'), 'nombre');
    }

    public static function nombreVacio(): self
    {
        return new self(Texto::de('solicitudes.cultivos.errores.nombre_vacio'), 'nombre');
    }

    public static function nombreMuyLargo(): self
    {
        return new self(Texto::de('solicitudes.cultivos.errores.nombre_largo'), 'nombre');
    }
}
