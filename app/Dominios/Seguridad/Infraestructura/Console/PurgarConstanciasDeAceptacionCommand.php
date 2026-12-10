<?php

namespace App\Dominios\Seguridad\Infraestructura\Console;

use App\Dominios\Seguridad\Aplicacion\PurgarConstanciasDeAceptacion;
use Illuminate\Console\Command;

/**
 * `php artisan cuentas:purgar-constancias`: una vez al día borra la constancia de aceptación de las cuentas eliminadas hace
 * más de `retencion.aceptaciones_meses` (ADR 0047, punto 6). Idempotente.
 */
final class PurgarConstanciasDeAceptacionCommand extends Command
{
    protected $signature = 'cuentas:purgar-constancias';

    protected $description = 'Borra la constancia de aceptación de las cuentas eliminadas cuyo plazo de retención venció';

    public function handle(PurgarConstanciasDeAceptacion $purgar): int
    {
        $this->info(sprintf('Cuentas con la constancia borrada: %d.', $purgar->ejecutar()));

        return self::SUCCESS;
    }
}
