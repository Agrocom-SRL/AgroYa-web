<?php

namespace App\Dominios\Solicitudes\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio: una solicitud quedó `abierta` y es visible para
 * los operadores. La negociación avisa a los operadores cuyas preferencias coinciden con
 * las hectáreas, el departamento y el tipo de aplicación. DTO de primitivos.
 *
 * `tipoAplicacion` y `departamentoCodigo` alimentan los filtros del proveedor (ADR 0045); el
 * departamento llega `null` hasta que la solicitud lo guarde (ubicación por departamento). `proveedorExcluidoId` es
 * el proveedor que no debe recibir el aviso: el que rescindió la solicitud de la que esta es una republicación (ADR 0064).
 */
final readonly class SolicitudAbierta implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $solicitudId,
        public int $clienteId,
        public int $clienteUsuarioId,
        public string $hectareas,
        public string $precioHa,
        public ?string $tipoAplicacion = null,
        public ?string $departamentoCodigo = null,
        public ?int $proveedorExcluidoId = null,
        public bool $amplia = false,
    ) {}
}
