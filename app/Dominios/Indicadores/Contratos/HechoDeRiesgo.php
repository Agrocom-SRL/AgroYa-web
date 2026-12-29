<?php

namespace App\Dominios\Indicadores\Contratos;

use DateTimeInterface;

/**
 * Un hecho CONFIRMADO en contra de una cuenta. `tipo`: `rescision`, `reclamo_en_contra`, `reclamo_parcial` o
 * `reporte_confirmado`. `contraparte`: `cliente:ID`, `proveedor:ID` o `usuario:ID`. `puntos` solo lo trae la rescisión.
 */
final readonly class HechoDeRiesgo
{
    public function __construct(
        public string $tipo,
        public DateTimeInterface $fecha,
        public ?int $solicitudId,
        public string $contraparte,
        public ?int $puntos = null,
        public ?string $ruta = null,
        public ?int $origenId = null,
    ) {}
}
