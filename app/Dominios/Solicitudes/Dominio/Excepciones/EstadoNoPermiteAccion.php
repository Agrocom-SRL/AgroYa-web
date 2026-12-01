<?php

namespace App\Dominios\Solicitudes\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * La solicitud ya no está en un estado que admita la acción pedida (rescindir o
 * finalizar el servicio): la API responde 409 con el `codigo` estable que la app traduce
 * en pantalla (`estado_no_permite_rescindir`, `estado_no_permite_finalizar`).
 */
final class EstadoNoPermiteAccion extends RuntimeException
{
    private function __construct(public readonly string $codigo)
    {
        parent::__construct(Texto::de("solicitudes.errores.{$codigo}"));
    }

    public static function rescindir(): self
    {
        return new self('estado_no_permite_rescindir');
    }

    public static function finalizar(): self
    {
        return new self('estado_no_permite_finalizar');
    }
}
