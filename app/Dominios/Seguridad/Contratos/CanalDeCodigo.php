<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Por dónde le llega un código a la persona (ADR 0046, punto 27): solo `correo` desde el ADR 0089. WhatsApp se retiró
 * (ADR 0086) y el SMS también (ADR 0089, por costo).
 */
enum CanalDeCodigo: string
{
    case Correo = 'correo';
}
