<?php

namespace App\Dominios\Flota\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/** El dron es de la cuenta, pero hoy no puede ser su principal (ADR 0105): 409 con el código que la app reconoce. */
final class DronPrincipalInvalido extends RuntimeException
{
    private function __construct(public readonly string $codigo)
    {
        parent::__construct(Texto::de("flota.principal.errores.{$codigo}"));
    }

    public static function dronNoAprobado(): self
    {
        return new self('dron_no_aprobado');
    }

    public static function dronEnOtroEquipo(): self
    {
        return new self('dron_en_otro_equipo');
    }

    public static function operadorNoDisponible(): self
    {
        return new self('operador_no_disponible');
    }
}
