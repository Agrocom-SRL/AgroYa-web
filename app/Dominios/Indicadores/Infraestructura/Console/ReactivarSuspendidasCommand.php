<?php

namespace App\Dominios\Indicadores\Infraestructura\Console;

use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use Illuminate\Console\Command;

final class ReactivarSuspendidasCommand extends Command
{
    protected $signature = 'cuentas:reactivar-suspendidas';

    protected $description = 'Levanta las suspensiones con fecha cumplida (ADR 0116)';

    public function handle(AccionesSobreCuenta $acciones): int
    {
        $this->info('Reactivadas: '.$acciones->reactivarVencidas());

        return self::SUCCESS;
    }
}
