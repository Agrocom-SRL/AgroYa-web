<?php

namespace App\Dominios\Notificaciones\Infraestructura\Broadcast;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Silencioso (ADR 0066): el estado de la cuenta cambió (la aprobaron, la pusieron o sacaron de «en espera» o completó sus documentos). La app
 * relee `GET /api/cuenta/mis-datos`, que trae el estado, los faltantes, la espera y los permisos ya calculados. Va solo al `usuario.{id}` de
 * la cuenta; carga cerrada y mínima, sin el motivo de la espera ni datos de nadie más. No genera push (el aviso de la bandeja lo hace por su lado).
 */
final class CuentaActualizada implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [2, 10];

    public string $queue = 'envivo';

    public function __construct(
        public readonly int $usuarioId,
        public readonly string $motivo,
        public readonly string $estado,
        public readonly bool $enEspera,
        public readonly bool $documentosCompletos,
        public readonly string $ocurridoEn,
    ) {}

    public function broadcastAs(): string
    {
        return 'cuenta.actualizada';
    }

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("usuario.{$this->usuarioId}")];
    }

    /** @return array{motivo: string, estado: string, en_espera: bool, documentos_completos: bool, ocurrido_en: string} */
    public function broadcastWith(): array
    {
        return [
            'motivo' => $this->motivo,
            'estado' => $this->estado,
            'en_espera' => $this->enEspera,
            'documentos_completos' => $this->documentosCompletos,
            'ocurrido_en' => $this->ocurridoEn,
        ];
    }
}
