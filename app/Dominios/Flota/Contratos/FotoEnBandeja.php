<?php

namespace App\Dominios\Flota\Contratos;

use DateTimeInterface;

/** Una foto de dron en la bandeja de Verificación (ADR 0096, F2b): lo que la vista muestra, sin el modelo de Flota. */
final readonly class FotoEnBandeja
{
    public function __construct(
        public int $id,
        public int $dronId,
        public string $dron,
        public string $proveedor,
        public string $estado,
        public string $archivo,
        public ?string $motivo,
        public ?DateTimeInterface $subidaEn,
    ) {}
}
