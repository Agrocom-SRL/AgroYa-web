<?php

namespace App\Dominios\Notificaciones\Infraestructura\Broadcast;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Silencioso: se retiraron de la bandeja los avisos de una solicitud que ya no está disponible. La app relee `GET /api/notificaciones`.
 * Va solo al `usuario.{id}` de quien tenía el aviso; carga cerrada, sin datos del cliente ni de otros proveedores. No genera push.
 */
final class AvisosDeSolicitudRetirados implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [2, 10];

    public string $queue = 'envivo';

    /** @param  list<int>  $usuarios */
    public function __construct(
        public readonly int $solicitudId,
        public readonly array $usuarios,
        public readonly string $ocurridoEn,
    ) {}

    public function broadcastAs(): string
    {
        return 'avisos.retirados';
    }

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return array_map(static fn (int $usuarioId): Channel => new PrivateChannel("usuario.{$usuarioId}"), $this->usuarios);
    }

    /** @return array{solicitud_id: int, ocurrido_en: string} */
    public function broadcastWith(): array
    {
        return ['solicitud_id' => $this->solicitudId, 'ocurrido_en' => $this->ocurridoEn];
    }
}
