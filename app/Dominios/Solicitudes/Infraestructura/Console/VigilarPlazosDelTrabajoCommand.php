<?php

namespace App\Dominios\Solicitudes\Infraestructura\Console;

use App\Dominios\Solicitudes\Aplicacion\VigilarPlazosDelTrabajo;
use Illuminate\Console\Command;

/** `php artisan solicitudes:vigilar-plazos`: vence las propuestas sin respuesta y avisa de los inicios vencidos (ADR 0058). Cada 10 minutos; idempotente. */
final class VigilarPlazosDelTrabajoCommand extends Command
{
    protected $signature = 'solicitudes:vigilar-plazos';

    protected $description = 'Vence las propuestas de reprogramación y de rescisión de común acuerdo sin respuesta y avisa de los inicios vencidos';

    public function handle(VigilarPlazosDelTrabajo $vigilar): int
    {
        $resultado = $vigilar->ejecutar();

        $this->info(sprintf('Propuestas vencidas: %d. Inicios vencidos avisados: %d.', $resultado['propuestas_vencidas'], $resultado['inicios_vencidos']));

        return self::SUCCESS;
    }
}
