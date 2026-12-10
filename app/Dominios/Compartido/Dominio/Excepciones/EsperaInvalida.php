<?php

namespace App\Dominios\Compartido\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/** Poner o quitar de «en espera» una cuenta de una forma que no corresponde (ADR 0066). */
final class EsperaInvalida extends RuntimeException
{
    public static function motivoRequerido(): self
    {
        return new self(Texto::de('aprobacion.espera.errores.motivo_requerido'));
    }

    public static function yaEstaEnEspera(): self
    {
        return new self(Texto::de('aprobacion.espera.errores.ya_esta_en_espera'));
    }

    public static function noEstaEnEspera(): self
    {
        return new self(Texto::de('aprobacion.espera.errores.no_esta_en_espera'));
    }

    public static function cuentaDadaDeBaja(): self
    {
        return new self(Texto::de('aprobacion.espera.errores.cuenta_dada_de_baja'));
    }

    public static function sinCuenta(): self
    {
        return new self(Texto::de('aprobacion.espera.errores.sin_cuenta'));
    }
}
