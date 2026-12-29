<?php

namespace App\Dominios\Indicadores\Infraestructura\Console;

use App\Dominios\Indicadores\Aplicacion\Indicadores;
use Illuminate\Console\Command;

final class RecalcularIndicadoresCommand extends Command
{
    protected $signature = 'indicadores:recalcular';

    protected $description = 'Recalcula la posición del indicador de color de clientes y operadores (ADR 0111).';

    public function handle(Indicadores $indicadores): int
    {
        $this->info("Cuentas recalculadas: {$indicadores->refrescarTodos()}");

        return self::SUCCESS;
    }
}
