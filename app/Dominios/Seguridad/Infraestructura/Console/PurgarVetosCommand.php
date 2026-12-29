<?php

namespace App\Dominios\Seguridad\Infraestructura\Console;

use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use Illuminate\Console\Command;

final class PurgarVetosCommand extends Command
{
    protected $signature = 'vetos:purgar';

    protected $description = 'Borra las huellas de los vetos que cumplieron su plazo (ADR 0116)';

    public function handle(VetosDeCuentas $vetos): int
    {
        $this->info('Vetos cumplidos: '.$vetos->purgar());

        return self::SUCCESS;
    }
}
