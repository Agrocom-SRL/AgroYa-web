<?php

namespace App\Dominios\Soporte\Infraestructura;

use App\Dominios\Soporte\Aplicacion\EliminacionDeSoporte;
use App\Dominios\Soporte\Aplicacion\ParametrosDeSoporte;
use App\Dominios\Soporte\Contratos\LecturaTicketsDeLaWeb;
use App\Dominios\Soporte\Contratos\TicketsDelServicio;
use App\Dominios\Soporte\Infraestructura\Console\BorrarDatosDeTicketsWebCommand;
use App\Dominios\Soporte\Infraestructura\Console\CerrarTicketsSinRespuestaCommand;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Soporte` (ADR 0057): los tickets que clientes y proveedores le escriben a soporte desde las
 * apps y que se atienden en el panel. Registra el namespace de vistas `soporte::`, el límite de envíos y el
 * comando del cierre automático; lee cuentas, proveedores y servicios por los contratos de sus módulos.
 */
final class SoporteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Eliminación de cuenta (ADR 0047): se borran las capturas y el texto de la persona; Seguridad lo recibe por tag.
        $this->app->tag(EliminacionDeSoporte::class, 'eliminacion.participantes');

        // Un ticket sin cerrar sobre un servicio abre la lectura de su chat por el personal (ADR 0047).
        $this->app->bind(TicketsDelServicio::class, TicketsDelServicioEloquent::class);
        $this->app->bind(LecturaTicketsDeLaWeb::class, LecturaTicketsDeLaWebEloquent::class);
    }

    public function boot(): void
    {
        View::addNamespace('soporte', app_path('Dominios/Soporte/Infraestructura/Http/Views'));

        // Contra el abuso (ADR 0057): los envíos de tickets nuevos se cuentan por cuenta, no por IP (las apps comparten red).
        RateLimiter::for('soporte-tickets', function (Request $request): array {
            $cuenta = (string) ($request->user('sanctum')?->getAuthIdentifier() ?? $request->ip());

            return [Limit::perHour(app(ParametrosDeSoporte::class)->enviosPorHora())->by('soporte-tickets|'.$cuenta)];
        });

        if ($this->app->runningInConsole()) {
            $this->commands([CerrarTicketsSinRespuestaCommand::class, BorrarDatosDeTicketsWebCommand::class]);
        }
    }
}
