<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use RuntimeException;

/**
 * La edición única o la solicitud de cambio de datos personales no procede (ADR 0088). Lleva el `codigo` y el estado HTTP de la
 * respuesta; el mensaje ya viene en español, listo para mostrar.
 */
final class CambioDeDatosRechazado extends RuntimeException
{
    public function __construct(public readonly string $codigo, public readonly int $estadoHttp, string $mensaje, public readonly ?string $campo = null)
    {
        parent::__construct($mensaje);
    }

    public static function de(string $codigo, int $estadoHttp, ?string $campo = null): self
    {
        return new self($codigo, $estadoHttp, __("seguridad.datos_personales.{$codigo}"), $campo);
    }
}
