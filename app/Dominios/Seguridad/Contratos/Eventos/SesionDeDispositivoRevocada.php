<?php

namespace App\Dominios\Seguridad\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * La sesión de un aparato dejó de valer (cierre de sesión, revocación desde el panel, cambio de contraseña o
 * eliminación de la cuenta). Quien guarde algo ligado a esa sesión —el token de push (ADR 0059)— lo borra al recibirlo.
 * DTO de primitivos.
 */
final readonly class SesionDeDispositivoRevocada implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $tokenDispositivoId,
        public int $usuarioId,
    ) {}
}
