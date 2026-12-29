<?php

namespace App\Dominios\Soporte\Infraestructura\Console;

use App\Dominios\Soporte\Aplicacion\BorrarDatosDeTicketsWeb;
use Illuminate\Console\Command;

final class BorrarDatosDeTicketsWebCommand extends Command
{
    protected $signature = 'soporte:borrar-datos-web';

    protected $description = 'Borra nombre, contacto y mensajes de los tickets web cerrados hace más del plazo (ADR 0112).';

    public function handle(BorrarDatosDeTicketsWeb $borrar): int
    {
        $this->info("Tickets borrados: {$borrar->ejecutar()}");

        return self::SUCCESS;
    }
}
