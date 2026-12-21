<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Flota\Aplicacion\EliminacionDeFlota;
use App\Dominios\Flota\Aplicacion\IncrementarCiclosBateriaDron;
use App\Dominios\Flota\Contratos\BandejaDeFotosDeDron;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Flota\Contratos\LecturaOperadoresDeEquipos;
use App\Dominios\Flota\Infraestructura\Busqueda\BusquedaDrones;
use App\Dominios\Flota\Infraestructura\Console\EquiposDeIndependientesCommand;
use App\Dominios\Operaciones\Contratos\Eventos\RecargaRegistrada;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Flota` (ADR 0029, ADR 0036): contratos de lectura para
 * `Proveedores` y la asignación, el namespace de vistas `flota::` y los
 * oyentes de otros módulos.
 *
 * - `RecargaRegistrada` (Operaciones): suma un ciclo de batería al dron del
 *   marketplace enlazado a la sesión.
 */
final class FlotaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BandejaDeFotosDeDron::class, BandejaDeFotosDeDronEloquent::class);
        $this->app->bind(LecturaDrones::class, LecturaDronesEloquent::class);
        $this->app->bind(LecturaEquipos::class, LecturaEquiposEloquent::class);
        $this->app->bind(LecturaIntegrantesDeEquipo::class, LecturaIntegrantesDeEquipoEloquent::class);
        $this->app->bind(LecturaOperadoresDeEquipos::class, LecturaOperadoresDeEquiposEloquent::class);

        // Eliminación de cuenta (ADR 0047): las fotos de los drones del proveedor se borran con sus derivados.
        $this->app->tag(EliminacionDeFlota::class, 'eliminacion.participantes');

        // Buscador global (`busqueda.proveedores`): el agregador de Seguridad
        // no conoce estas clases, las recibe por tag.
        $this->app->tag(BusquedaDrones::class, 'busqueda.proveedores');
    }

    public function boot(): void
    {
        View::addNamespace('flota', app_path('Dominios/Flota/Infraestructura/Http/Views'));

        Event::listen(function (RecargaRegistrada $evento): void {
            app(IncrementarCiclosBateriaDron::class)->ejecutar($evento->dronId);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([EquiposDeIndependientesCommand::class]);
        }
    }
}
