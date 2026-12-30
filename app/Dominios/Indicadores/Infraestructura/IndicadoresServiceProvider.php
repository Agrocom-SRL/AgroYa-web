<?php

namespace App\Dominios\Indicadores\Infraestructura;

use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use App\Dominios\Indicadores\Aplicacion\BorrarIndicadorAlEliminar;
use App\Dominios\Indicadores\Aplicacion\Indicadores;
use App\Dominios\Indicadores\Contratos\EnlaceACalificacion;
use App\Dominios\Indicadores\Contratos\FuenteDeCalificaciones;
use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\PestanasDeConducta;
use App\Dominios\Indicadores\Infraestructura\Console\ReactivarSuspendidasCommand;
use App\Dominios\Indicadores\Infraestructura\Console\RecalcularIndicadoresCommand;
use App\Dominios\Indicadores\Infraestructura\Http\Controllers\Web\AccionesDeCuentaController;
use App\Dominios\Indicadores\Infraestructura\Http\Controllers\Web\CuentasPorRevisarController;
use App\Dominios\Indicadores\Infraestructura\Http\EnlaceACalificacionDeCuenta;
use App\Dominios\Indicadores\Infraestructura\Http\Pestanas;
use App\Dominios\Seguridad\Contratos\ActividadDeCuentas;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class IndicadoresServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Indicadores::class, fn (Application $app): Indicadores => new Indicadores(
            $app->tagged('indicadores.directorios'),
            $app->tagged('indicadores.hechos'),
            $app->make(FuenteDeCalificaciones::class),
            $app->make(ActividadDeCuentas::class),
            $app->tagged('indicadores.acciones'),
            $app->make(VetosDeCuentas::class),
        ));
        $this->app->bind(IndicadoresDeCuentas::class, Indicadores::class);
        $this->app->when(AccionesSobreCuenta::class)->needs('$estados')->giveTagged('indicadores.estados');
        $this->app->bind(PestanasDeConducta::class, Pestanas::class);
        $this->app->when(AccionesDeCuentaController::class)->needs('$directorios')->giveTagged('indicadores.directorios');
        $this->app->when(CuentasPorRevisarController::class)->needs('$directorios')->giveTagged('indicadores.directorios');
        $this->app->bind(EnlaceACalificacion::class, EnlaceACalificacionDeCuenta::class);
        $this->app->when(EnlaceACalificacionDeCuenta::class)->needs('$directorios')->giveTagged('indicadores.directorios');
        $this->app->tag(BorrarIndicadorAlEliminar::class, 'eliminacion.participantes');
    }

    public function boot(): void
    {
        View::addNamespace('indicadores', app_path('Dominios/Indicadores/Infraestructura/Http/Views'));
        $this->commands([RecalcularIndicadoresCommand::class, ReactivarSuspendidasCommand::class]);
    }
}
