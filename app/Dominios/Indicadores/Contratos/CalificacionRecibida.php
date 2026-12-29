<?php

namespace App\Dominios\Indicadores\Contratos;

use DateTimeInterface;

final readonly class CalificacionRecibida
{
    public function __construct(
        public int $estrellas,
        public int $solicitudId,
        public string $contraparte,
        public DateTimeInterface $fecha,
    ) {}
}
