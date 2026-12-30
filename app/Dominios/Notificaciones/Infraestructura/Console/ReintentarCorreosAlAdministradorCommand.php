<?php

namespace App\Dominios\Notificaciones\Infraestructura\Console;

use App\Dominios\Notificaciones\Aplicacion\EnviarCorreosPendientesAlAdministrador;
use App\Dominios\Notificaciones\Infraestructura\Jobs\EnviarCorreoAlAdministrador;
use Illuminate\Console\Command;
use Throwable;

/**
 * `php artisan notificaciones:reintentar-correos-administrador`: vuelve a encolar lo no enviado de las últimas 24 horas
 * (ADR 0110). No duplica: el job es único por grupo y solo envía las filas que siguen pendientes.
 */
final class ReintentarCorreosAlAdministradorCommand extends Command
{
    protected $signature = 'notificaciones:reintentar-correos-administrador';

    protected $description = 'Reintenta los correos de avisos al administrador que quedaron sin enviar';

    /** Margen para no adelantarse a la espera que agrupa ni a un envío en curso. */
    private const int MINUTOS_DE_MARGEN = 10;

    public function handle(EnviarCorreosPendientesAlAdministrador $pendientes): int
    {
        foreach ($pendientes->gruposPendientes(self::MINUTOS_DE_MARGEN) as $grupo) {
            try {
                EnviarCorreoAlAdministrador::dispatch($grupo);
            } catch (Throwable $excepcion) {
                report($excepcion);
            }
        }

        return self::SUCCESS;
    }
}
