<?php

namespace App\Dominios\Proveedores\Infraestructura\Console;

use App\Dominios\Proveedores\Aplicacion\SepararEquipoAgrocom;
use Illuminate\Console\Command;

/** `php artisan proveedores:separar-equipo-agrocom [--aplicar]` (ADR 0119). Sin `--aplicar` solo informa lo que haría. */
final class SepararEquipoAgrocomCommand extends Command
{
    private const MOTIVOS = [
        'titular' => 'es la cuenta titular de la cuenta interna',
        'cuenta' => 'su cuenta no es de la app de operador',
        'ya_titular' => 'ya es titular de otra cuenta',
        'trabajo_abierto' => 'tiene trabajos sin cerrar',
        'oferta_abierta' => 'tiene ofertas abiertas',
    ];

    protected $signature = 'proveedores:separar-equipo-agrocom {--aplicar : Guarda los cambios; sin esta opción solo simula}';

    protected $description = 'Da a cada operador de la cuenta interna de Agrocom su propia cuenta del equipo';

    public function handle(SepararEquipoAgrocom $separar): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $filas = $separar->ejecutar($aplicar);

        foreach ($filas as $fila) {
            $resultado = $fila['motivo'] === null
                ? ($aplicar ? 'separado' : 'se separaría').($fila['drones'] === [] ? ', sin drones' : ', con: '.implode(', ', $fila['drones']))
                : 'no se mueve: '.self::MOTIVOS[$fila['motivo']].($fila['solicitudes'] === [] ? '' : ' (solicitudes '.implode(', ', $fila['solicitudes']).')');

            $this->line("Operador {$fila['operador_id']} · {$fila['nombre']}: {$resultado}");
        }

        $movidos = count(array_filter($filas, static fn (array $fila): bool => $fila['motivo'] === null));
        $this->info($aplicar ? "Separados: {$movidos} de ".count($filas).'.' : "Simulación: se separarían {$movidos} de ".count($filas).'. Usa --aplicar para guardar.');

        return self::SUCCESS;
    }
}
