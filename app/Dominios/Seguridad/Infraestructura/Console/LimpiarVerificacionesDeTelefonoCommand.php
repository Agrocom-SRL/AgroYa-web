<?php

namespace App\Dominios\Seguridad\Infraestructura\Console;

use App\Dominios\Seguridad\Aplicacion\LimpiarVerificacionesDeTelefono;
use Illuminate\Console\Command;

/** `php artisan cuentas:limpiar-verificaciones-telefono`: cada hora borra los datos de las verificaciones vencidas (ADR 0071). Idempotente. */
final class LimpiarVerificacionesDeTelefonoCommand extends Command
{
    protected $signature = 'cuentas:limpiar-verificaciones-telefono';

    protected $description = 'Borra el teléfono y los hashes de las verificaciones de teléfono por WhatsApp ya vencidas';

    public function handle(LimpiarVerificacionesDeTelefono $limpiar): int
    {
        $this->info(sprintf('Verificaciones limpiadas: %d.', $limpiar->ejecutar()));

        return self::SUCCESS;
    }
}
