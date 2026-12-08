<?php

namespace App\Dominios\Soporte\Infraestructura\Console;

use App\Dominios\Soporte\Aplicacion\CerrarTicketsSinRespuesta;
use Illuminate\Console\Command;

/**
 * `php artisan soporte:cerrar-sin-respuesta`: cierra los tickets respondidos a los que la persona no contestó en
 * `soporte.autocierre_dias` (ADR 0057). Se programa una vez al día en `routes/console.php`; es idempotente.
 */
final class CerrarTicketsSinRespuestaCommand extends Command
{
    protected $signature = 'soporte:cerrar-sin-respuesta';

    protected $description = 'Cierra los tickets de soporte respondidos que la persona no contestó a tiempo';

    public function handle(CerrarTicketsSinRespuesta $cierre): int
    {
        $this->info(sprintf('Tickets cerrados por falta de respuesta: %d.', $cierre->ejecutar()));

        return self::SUCCESS;
    }
}
