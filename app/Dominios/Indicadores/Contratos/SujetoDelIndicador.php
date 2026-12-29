<?php

namespace App\Dominios\Indicadores\Contratos;

/** La cuenta que se mide y los registros del marketplace que son suyos. `proveedorId` solo si la cuenta es la titular. */
final readonly class SujetoDelIndicador
{
    public function __construct(
        public int $usuarioId,
        public string $tipo,
        public ?int $clienteId = null,
        public ?int $proveedorId = null,
        public ?int $operadorId = null,
        public bool $suspendida = false,
    ) {}
}
