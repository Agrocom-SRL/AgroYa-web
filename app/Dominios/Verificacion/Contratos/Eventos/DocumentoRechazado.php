<?php

namespace App\Dominios\Verificacion\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio: un administrador rechazó una foto de la verificación de identidad de un cliente (la selfie o el documento),
 * con su motivo. `Notificaciones` le avisa a la cuenta para que la suba de nuevo. Se anuncia solo para el cliente: el rechazo
 * de un documento del proveedor se ve en su ficha. DTO de primitivos.
 */
final readonly class DocumentoRechazado implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $documentoId,
        public string $sujetoTipo,
        public int $sujetoId,
        public string $tipoDocumento,
        public string $motivo,
        /** @var list<int> */
        public array $usuariosDestinatarios,
    ) {}
}
