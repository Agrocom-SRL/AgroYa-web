<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Support\Carbon;

/**
 * Lo único que sabe quien inició una verificación del celular por código (ADR 0082): el identificador de la verificación y
 * los dos plazos. Nunca lleva el código ni dice si el número ya tiene cuenta.
 */
final readonly class VerificacionDeCelularIniciada
{
    public function __construct(
        public string $verificacionId,
        public Carbon $expiraEn,
        public Carbon $reenviarEn,
    ) {}
}
