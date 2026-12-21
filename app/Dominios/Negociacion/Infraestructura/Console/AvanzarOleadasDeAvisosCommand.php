<?php

namespace App\Dominios\Negociacion\Infraestructura\Console;

use App\Dominios\Negociacion\Aplicacion\OleadasDeAvisos;
use Illuminate\Console\Command;

/** `php artisan negociacion:avanzar-oleadas`: avisa al siguiente anillo de cada solicitud abierta y marca «en visto» (ADR 0099, B). Cada minuto; idempotente. */
final class AvanzarOleadasDeAvisosCommand extends Command
{
    protected $signature = 'negociacion:avanzar-oleadas';

    protected $description = 'Avisa de las solicitudes abiertas al siguiente anillo de operadores y marca los avisos sin respuesta como en visto';

    public function handle(OleadasDeAvisos $oleadas): int
    {
        $resultado = $oleadas->avanzar();

        $this->info(sprintf('Anillos avisados: %d. Avisos en visto: %d.', $resultado['anillos'], $resultado['en_visto']));

        return self::SUCCESS;
    }
}
