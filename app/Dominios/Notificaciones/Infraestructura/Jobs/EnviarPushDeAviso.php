<?php

namespace App\Dominios\Notificaciones\Infraestructura\Jobs;

use App\Dominios\Notificaciones\Aplicacion\DispositivosPush;
use App\Dominios\Notificaciones\Dominio\MensajePush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Envía el push de un aviso a los aparatos de una cuenta, fuera de la petición y del evento en vivo (ADR 0059):
 * un FCM lento nunca retrasa el socket. Va en la cola `default` (la procesa el worker después de `envivo`),
 * tras confirmar la transacción y con reintentos acotados. Lo que decide SI se envía ya se resolvió antes de encolar.
 */
final class EnviarPushDeAviso implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public readonly int $usuarioId, public readonly MensajePush $mensaje)
    {
        $this->onQueue('default');
        $this->afterCommit();
    }

    public function handle(DispositivosPush $dispositivos): void
    {
        $dispositivos->enviarAhora($this->usuarioId, $this->mensaje);
    }
}
