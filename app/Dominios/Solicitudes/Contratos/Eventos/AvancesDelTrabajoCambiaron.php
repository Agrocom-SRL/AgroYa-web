<?php

namespace App\Dominios\Solicitudes\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio (ADR 0104): el operador subió o quitó una foto del avance de su trabajo. La negociación sincroniza la
 * pantalla de las dos partes y, si `avisar`, avisa al cliente (una foto por grupo, no una por foto). DTO de primitivos.
 */
final readonly class AvancesDelTrabajoCambiaron implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $solicitudId,
        public int $avanceId,
        public int $clienteUsuarioId,
        public int $proveedorId,
        public bool $avisar,
    ) {}
}
