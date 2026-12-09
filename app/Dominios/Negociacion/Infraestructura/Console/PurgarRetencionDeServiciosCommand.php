<?php

namespace App\Dominios\Negociacion\Infraestructura\Console;

use App\Dominios\Negociacion\Aplicacion\PurgarRetencionDeServicios;
use Illuminate\Console\Command;

/**
 * `php artisan servicios:purgar-retencion`: una vez al día borra el chat (mensajes y fotos) y el texto de los reclamos de los
 * servicios cerrados hace más de `retencion.servicio_meses` (ADR 0047, punto 9). Idempotente.
 */
final class PurgarRetencionDeServiciosCommand extends Command
{
    protected $signature = 'servicios:purgar-retencion';

    protected $description = 'Borra el chat y el texto de los reclamos de los servicios cuyo plazo de retención venció';

    public function handle(PurgarRetencionDeServicios $purgar): int
    {
        $resultado = $purgar->ejecutar();

        $this->info(sprintf('Servicios purgados: %d. Mensajes: %d. Fotos: %d.', $resultado['servicios'], $resultado['mensajes'], $resultado['fotos']));

        return self::SUCCESS;
    }
}
