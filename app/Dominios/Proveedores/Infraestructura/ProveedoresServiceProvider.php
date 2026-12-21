<?php

namespace App\Dominios\Proveedores\Infraestructura;

use App\Dominios\Proveedores\Aplicacion\ActualizarCalificacionDeProveedor;
use App\Dominios\Proveedores\Aplicacion\ActualizarTasasDeProveedor;
use App\Dominios\Proveedores\Aplicacion\AlcanceDelSolicitante;
use App\Dominios\Proveedores\Aplicacion\EliminacionDeProveedor;
use App\Dominios\Proveedores\Aplicacion\ReaccionDeAprobacionADocumentos;
use App\Dominios\Proveedores\Aplicacion\ResolverFichaDeSujetoProveedor;
use App\Dominios\Proveedores\Aplicacion\SujetosEquivalentes;
use App\Dominios\Proveedores\Contratos\AlcanceDeSujetoProveedor;
use App\Dominios\Proveedores\Contratos\CalificacionDeProveedores;
use App\Dominios\Proveedores\Contratos\EscrituraDeDatosPropiosDelProveedor;
use App\Dominios\Proveedores\Contratos\FichaDeSujetoProveedor;
use App\Dominios\Proveedores\Contratos\LecturaDeDatosPropiosDelProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\ReaccionADocumentoDeSujeto;
use App\Dominios\Proveedores\Contratos\ReputacionDeProveedores;
use App\Dominios\Proveedores\Contratos\SujetosEquivalentesDeProveedor;
use App\Dominios\Proveedores\Infraestructura\Busqueda\BusquedaProveedores;
use App\Dominios\Proveedores\Infraestructura\Console\AsignarTitularPropioCommand;
use App\Dominios\Proveedores\Infraestructura\Console\RecordarDocumentosDeOperadoresCommand;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Proveedores` (ADR 0028, 0032 y 0036): los contratos que
 * `Flota`, `Solicitudes` y `Verificacion` consumen, el namespace de vistas `proveedores::` y los comandos
 * propios (de asignación y de recordatorio de operadores). Los contratos y el comando de los documentos
 * de verificación los cablea `VerificacionServiceProvider` desde la F-A del ADR 0100.
 */
final class ProveedoresServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Eliminación de cuenta (ADR 0047): lo que este módulo aporta; Seguridad lo recibe por tag.
        $this->app->tag(EliminacionDeProveedor::class, 'eliminacion.participantes');

        $this->app->bind(LecturaProveedores::class, LecturaProveedoresEloquent::class);
        $this->app->bind(LecturaDeDatosPropiosDelProveedor::class, LecturaDeDatosPropiosDelProveedorEloquent::class);
        $this->app->bind(EscrituraDeDatosPropiosDelProveedor::class, EscrituraDeDatosPropiosDelProveedorEloquent::class);
        $this->app->bind(ReputacionDeProveedores::class, ActualizarTasasDeProveedor::class);
        $this->app->bind(CalificacionDeProveedores::class, ActualizarCalificacionDeProveedor::class);

        // Lo que `Verificacion` pide por contrato para no tocar `Proveedor`/`Operador` ni la aprobación
        // directo (F-A del ADR 0100: antes de esa fase, `Verificacion` (entonces parte de este módulo)
        // los resolvía ella misma).
        $this->app->bind(AlcanceDeSujetoProveedor::class, AlcanceDelSolicitante::class);
        $this->app->bind(FichaDeSujetoProveedor::class, ResolverFichaDeSujetoProveedor::class);
        $this->app->bind(ReaccionADocumentoDeSujeto::class, ReaccionDeAprobacionADocumentos::class);
        $this->app->bind(SujetosEquivalentesDeProveedor::class, SujetosEquivalentes::class);

        // Buscador global (`busqueda.proveedores`): el agregador de Seguridad
        // no conoce estas clases, las recibe por tag.
        $this->app->tag(BusquedaProveedores::class, 'busqueda.proveedores');
    }

    public function boot(): void
    {
        View::addNamespace('proveedores', app_path('Dominios/Proveedores/Infraestructura/Http/Views'));

        if ($this->app->runningInConsole()) {
            $this->commands([AsignarTitularPropioCommand::class, RecordarDocumentosDeOperadoresCommand::class]);
        }
    }
}
