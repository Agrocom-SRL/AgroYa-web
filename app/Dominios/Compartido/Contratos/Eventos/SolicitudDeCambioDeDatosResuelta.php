<?php

namespace App\Dominios\Compartido\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Un administrador resolvió una solicitud de cambio de datos personales (ADR 0088): `aprobada` o `rechazada`, con el motivo
 * del rechazo. `Notificaciones` le avisa a la cuenta que la envió (bandeja y push). DTO de primitivos, despachado tras
 * confirmar la transacción.
 */
final readonly class SolicitudDeCambioDeDatosResuelta implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $solicitudId,
        public int $usuarioId,
        public bool $aprobada,
        public ?string $motivoRechazo,
    ) {}
}
