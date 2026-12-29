<?php

namespace App\Dominios\Notificaciones\Infraestructura\Jobs;

use App\Dominios\Notificaciones\Aplicacion\EnviarCorreosPendientesAlAdministrador;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Un envío por grupo (ADR 0110): mientras espera, lo nuevo del mismo grupo se suma a él. */
final class EnviarCorreoAlAdministrador implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** El candado de unicidad no sobrevive a un job perdido. */
    public int $uniqueFor = 900;

    public function __construct(public readonly string $grupo) {}

    public function uniqueId(): string
    {
        return $this->grupo;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->grupo))->releaseAfter(30)->expireAfter(120)];
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(EnviarCorreosPendientesAlAdministrador $enviar): void
    {
        $enviar->ejecutar($this->grupo);
    }
}
