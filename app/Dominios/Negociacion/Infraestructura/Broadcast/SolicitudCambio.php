<?php

namespace App\Dominios\Negociacion\Infraestructura\Broadcast;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * El socket solo avisa: la app relee por la API. Carga cerrada, sin precios, nombres ni datos de otras ofertas.
 * Va a `solicitud.{id}` (salvo `mensaje_nuevo` y `avance_registrado`, que no revelan a terceros la actividad entre las partes) y a `usuario.{id}` de cada afectado.
 */
final class SolicitudCambio implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [2, 10];

    public string $queue = 'envivo';

    /** @param  list<int>  $usuarios */
    public function __construct(
        public readonly int $solicitudId,
        public readonly string $tipo,
        public readonly string $estado,
        public readonly bool $rescindida,
        public readonly array $usuarios,
        public readonly string $ocurridoEn,
    ) {}

    public function broadcastAs(): string
    {
        return 'solicitud.cambio';
    }

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        $canales = in_array($this->tipo, ['mensaje_nuevo', 'avance_registrado'], true) ? [] : [new PrivateChannel("solicitud.{$this->solicitudId}")];

        foreach ($this->usuarios as $usuarioId) {
            $canales[] = new PrivateChannel("usuario.{$usuarioId}");
        }

        return $canales;
    }

    /** @return array{solicitud_id: int, estado: string, rescindida: bool, tipo: string, ocurrido_en: string} */
    public function broadcastWith(): array
    {
        return [
            'solicitud_id' => $this->solicitudId,
            'estado' => $this->estado,
            'rescindida' => $this->rescindida,
            'tipo' => $this->tipo,
            'ocurrido_en' => $this->ocurridoEn,
        ];
    }
}
