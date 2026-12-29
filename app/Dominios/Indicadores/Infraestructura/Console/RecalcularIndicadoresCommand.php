<?php

namespace App\Dominios\Indicadores\Infraestructura\Console;

use App\Dominios\Indicadores\Aplicacion\Indicadores;
use Illuminate\Console\Command;

final class RecalcularIndicadoresCommand extends Command
{
    protected $signature = 'indicadores:recalcular {--faltantes : solo las cuentas que todavía no tienen posición}';

    protected $description = 'Recalcula la posición del indicador de color de clientes y operadores (ADR 0111).';

    public function handle(Indicadores $indicadores): int
    {
        $total = $this->option('faltantes') ? $indicadores->refrescarFaltantes() : $indicadores->refrescarTodos();
        $this->info("Cuentas recalculadas: {$total}");

        return self::SUCCESS;
    }
}
