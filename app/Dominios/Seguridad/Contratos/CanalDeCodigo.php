<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Por dónde le llega un código a la persona (ADR 0046, punto 27, y ADR 0086): `sms` va al teléfono de la cuenta y
 * `correo` al correo. WhatsApp se retiró (ADR 0086, que reemplaza al 0082).
 */
enum CanalDeCodigo: string
{
    case Sms = 'sms';
    case Correo = 'correo';

    /** Si el código va al teléfono de la cuenta. */
    public function esDeTelefono(): bool
    {
        return $this !== self::Correo;
    }
}
