<?php

namespace App\Dominios\Negociacion\Infraestructura\Broadcast;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Mensaje del chat, solo en su conversación (cliente + proveedor adjudicado). Una foto viaja como URL, nunca el binario.
 */
final class MensajeNuevo implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [2, 10];

    public string $queue = 'envivo';

    /** @param  array<string, mixed>  $mensaje */
    public function __construct(
        public readonly int $solicitudId,
        public readonly int $proveedorId,
        public readonly array $mensaje,
    ) {}

    public function broadcastAs(): string
    {
        return 'mensaje.nuevo';
    }

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("conversacion.{$this->solicitudId}.{$this->proveedorId}")];
    }

    /** @return array{solicitud_id: int, mensaje: array<string, mixed>} */
    public function broadcastWith(): array
    {
        return ['solicitud_id' => $this->solicitudId, 'mensaje' => $this->mensaje];
    }
}
