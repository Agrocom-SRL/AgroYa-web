<?php

namespace App\Dominios\Seguridad\Infraestructura\Console;

use App\Dominios\Seguridad\Dominio\EstadoDeEliminacion;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecEliminacion;
use Illuminate\Console\Command;

/**
 * `php artisan cuentas:eliminaciones-atrasadas`: cuenta las eliminaciones con la gracia vencida que siguen sin ejecutar.
 * Solo lee y solo muestra cantidades.
 */
final class ContarEliminacionesAtrasadasCommand extends Command
{
    protected $signature = 'cuentas:eliminaciones-atrasadas';

    protected $description = 'Cuenta las eliminaciones de cuenta vencidas sin ejecutar (solo lectura)';

    public function handle(): int
    {
        $vencidas = SecEliminacion::query()
            ->whereIn('estado', [EstadoDeEliminacion::Solicitada->value, EstadoDeEliminacion::Pospuesta->value])
            ->where('ejecutar_desde', '<=', now())
            ->get(['estado', 'tipo_cuenta', 'ejecutar_desde']);

        $this->info("Eliminaciones vencidas sin ejecutar: {$vencidas->count()}.");

        foreach ($vencidas->countBy(static fn (SecEliminacion $e): string => "{$e->estado->value}, {$e->getRawOriginal('tipo_cuenta')}") as $grupo => $cuantas) {
            $this->line("- {$grupo}: {$cuantas}");
        }

        if ($vencidas->isNotEmpty()) {
            $this->line('La más antigua venció el '.$vencidas->min('ejecutar_desde')?->toDateString().'.');
        }

        return self::SUCCESS;
    }
}
