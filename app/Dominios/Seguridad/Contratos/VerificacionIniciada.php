<?php

namespace App\Dominios\Seguridad\Contratos;

use Carbon\CarbonInterface;

/** Lo que la app necesita para pedirle a la persona que envíe su código por WhatsApp (ADR 0071). */
final readonly class VerificacionIniciada
{
    public function __construct(
        public string $verificacionId,
        public string $codigo,
        public string $texto,
        public string $enlaceWhatsapp,
        public string $numeroEmpresa,
        public CarbonInterface $expiraEn,
    ) {}
}
