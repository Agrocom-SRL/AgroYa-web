<?php

namespace App\Dominios\Compartido\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Un administrador le escribió a una cuenta (ADR 0116). */
final readonly class MensajeDelAdministradorEnviado implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $accionId,
        public int $usuarioId,
        public string $texto,
        public string $sujetoTipo,
        public int $sujetoId,
    ) {}
}
