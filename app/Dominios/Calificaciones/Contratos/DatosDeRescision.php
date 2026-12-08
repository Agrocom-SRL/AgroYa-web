<?php

namespace App\Dominios\Calificaciones\Contratos;

use DateTimeInterface;

/** Lo que `Solicitudes` sabe de un trabajo al rescindirlo y `Calificaciones` necesita para el tramo y la reincidencia. */
final readonly class DatosDeRescision
{
    public function __construct(
        public int $solicitudId,
        /** `cliente` o `proveedor`: quien rescinde. */
        public string $parte,
        /** La cuenta que rescinde (sobre ella cuenta la reincidencia). */
        public int $cuentaUsuarioId,
        public int $clienteId,
        public ?int $proveedorId,
        public DateTimeInterface $adjudicadaEn,
        /** Instante en que abre el rango de inicio acordado; `null` si el trabajo no tiene rango. */
        public ?DateTimeInterface $inicioDesde,
        public bool $iniciada,
    ) {}
}
