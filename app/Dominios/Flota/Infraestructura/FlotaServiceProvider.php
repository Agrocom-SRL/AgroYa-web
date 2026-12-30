<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Flota\Aplicacion\AccionesParaElIndicador;
use App\Dominios\Flota\Aplicacion\AprobarDronesPendientesDeProveedor;
use App\Dominios\Flota\Aplicacion\AprobarTodaLaFlotaDelOperador;
use App\Dominios\Flota\Aplicacion\DronPrincipal;
use App\Dominios\Flota\Aplicacion\EliminacionDeFlota;
use App\Dominios\Flota\Aplicacion\IncrementarCiclosBateriaDron;
use App\Dominios\Flota\Contratos\AprobacionEnCascadaDeDrones;
use App\Dominios\Flota\Contratos\AprobacionTotalDeFlota;
use App\Dominios\Flota\Contratos\BandejaDeFotosDeDron;
use App\Dominios\Flota\Contratos\DronDeOferta;
use App\Dominios\Flota\Contratos\EquiposDeOfertas;
use App\Dominios\Flota\Contratos\FlotaDeLaCuenta;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Flota\Contratos\LecturaOperadoresDeEquipos;
use App\Dominios\Flota\Contratos\RelacionesDeFlota;
use App\Dominios\Flota\Contratos\TrasladoDeFlota;
use App\Dominios\Flota\Infraestructura\Busqueda\BusquedaDrones;
use App\Dominios\Flota\Infraestructura\Console\EquiposDeIndependientesCommand;
use App\Dominios\Operaciones\Contratos\Eventos\RecargaRegistrada;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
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
 * - `EstadoDeAprobacionCambiado` (Compartido, emitido por `Proveedores`): aprobar a un operador aprueba en
 *   cascada sus drones pendientes (ADR 0101, decisión del dueño del 2026-12-21).
 */
final class FlotaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(AccionesParaElIndicador::class, 'indicadores.acciones');
        $this->app->bind(BandejaDeFotosDeDron::class, BandejaDeFotosDeDronEloquent::class);
        $this->app->bind(LecturaDrones::class, LecturaDronesEloquent::class);
        $this->app->bind(LecturaEquipos::class, LecturaEquiposEloquent::class);
        $this->app->bind(LecturaIntegrantesDeEquipo::class, LecturaIntegrantesDeEquipoEloquent::class);
        $this->app->bind(LecturaOperadoresDeEquipos::class, LecturaOperadoresDeEquiposEloquent::class);
        $this->app->bind(AprobacionEnCascadaDeDrones::class, AprobarDronesPendientesDeProveedor::class);
        $this->app->bind(AprobacionTotalDeFlota::class, AprobarTodaLaFlotaDelOperador::class);
        $this->app->bind(EquiposDeOfertas::class, EquiposDeOfertasEloquent::class);
        $this->app->bind(DronDeOferta::class, DronPrincipal::class);
        $this->app->bind(FlotaDeLaCuenta::class, FlotaDeLaCuentaEloquent::class);
        $this->app->bind(RelacionesDeFlota::class, RelacionesDeFlotaEloquent::class);
        $this->app->bind(TrasladoDeFlota::class, TrasladoDeFlotaEloquent::class);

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

        // Decisión del dueño (2026-12-21; ADR 0101): aprobar a un operador (o al proveedor independiente
        // sincronizado con él, ADR 0096 punto 2) aprueba en cascada sus drones pendientes. Reacciona después
        // de que `Proveedores` comprometió su propia transacción (el evento es `ShouldDispatchAfterCommit`);
        // rechazar, suspender y rehabilitar no disparan esto. Ignora el aviso de un dron aprobado (el mismo
        // evento sirve a los tres sujetos) y el que no trae autor (no hay a quién atribuirle la cascada).
        Event::listen(function (EstadoDeAprobacionCambiado $evento): void {
            if (! in_array($evento->sujetoTipo, ['operador', 'proveedor'], true) || $evento->accion !== AccionAprobacion::Aprobar || $evento->actorUsuarioId === null) {
                return;
            }

            $operadorAprobadoId = $evento->sujetoTipo === 'operador' ? $evento->sujetoId : null;

            $proveedorId = $evento->sujetoTipo === 'proveedor'
                ? $evento->sujetoId
                : app(LecturaProveedores::class)->operador($evento->sujetoId)?->proveedorId;

            if ($proveedorId === null) {
                return;
            }

            app(AprobacionEnCascadaDeDrones::class)->aprobarPendientesDe($proveedorId, $evento->actorUsuarioId, 'aprobado con el operador', $operadorAprobadoId);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([EquiposDeIndependientesCommand::class]);
        }
    }
}
