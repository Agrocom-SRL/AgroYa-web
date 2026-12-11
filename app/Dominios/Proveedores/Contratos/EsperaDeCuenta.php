<?php

namespace App\Dominios\Proveedores\Contratos;

/** Que un administrador tiene la cuenta «en espera» (ADR 0066), desde cuándo y por qué. */
final readonly class EsperaDeCuenta
{
    public function __construct(public string $desde, public ?string $motivo) {}
}
