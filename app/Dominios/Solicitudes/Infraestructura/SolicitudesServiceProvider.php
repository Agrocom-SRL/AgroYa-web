<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\RefrescoAlGuardar;
use App\Dominios\Solicitudes\Aplicacion\AccionesParaElIndicador;
use App\Dominios\Solicitudes\Aplicacion\DirectorioDeClientes;
use App\Dominios\Solicitudes\Aplicacion\EliminacionDeAvances;
use App\Dominios\Solicitudes\Aplicacion\EliminacionDeCliente;
use App\Dominios\Solicitudes\Aplicacion\EliminacionDeMotivosDeRescision;
use App\Dominios\Solicitudes\Aplicacion\EstadoDeClienteDesdeConducta;
use App\Dominios\Solicitudes\Aplicacion\PasosDeSolicitudPorMaquina;
use App\Dominios\Solicitudes\Aplicacion\ReenviarClienteSiEstaCompleto;
use App\Dominios\Solicitudes\Aplicacion\ReputacionDeClientePorSolicitudes;
use App\Dominios\Solicitudes\Aplicacion\ResolucionDeServicioPorMaquina;
use App\Dominios\Solicitudes\Contratos\CierreDeServicios;
use App\Dominios\Solicitudes\Contratos\EscrituraDeDatosPropiosDelCliente;
use App\Dominios\Solicitudes\Contratos\FichaDeCuentaCliente;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaCultivos;
use App\Dominios\Solicitudes\Contratos\LecturaParaPreferentes;
use App\Dominios\Solicitudes\Contratos\LecturaDeDatosPropiosDelCliente;
use App\Dominios\Solicitudes\Contratos\LecturaDeFichaDeCliente;
use App\Dominios\Solicitudes\Contratos\LecturaEstadoDeCliente;
use App\Dominios\Solicitudes\Contratos\LecturaMapaDeSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaMercado;
use App\Dominios\Solicitudes\Contratos\LecturaServicios;
use App\Dominios\Solicitudes\Contratos\LecturaServiciosDelProveedor;
use App\Dominios\Solicitudes\Contratos\LecturaTrabajosTerminados;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;
use App\Dominios\Solicitudes\Contratos\ReputacionDeClientes;
use App\Dominios\Solicitudes\Contratos\ResolucionDeServicio;
use App\Dominios\Solicitudes\Contratos\RetencionDeAvances;
use App\Dominios\Solicitudes\Contratos\TrabajosAbiertosDeEquipos;
use App\Dominios\Solicitudes\Contratos\TrabajosParaPanel;
use App\Dominios\Solicitudes\Infraestructura\Busqueda\BusquedaClientes;
use App\Dominios\Solicitudes\Infraestructura\Console\RecordarDocumentosDeClientesCommand;
use App\Dominios\Solicitudes\Infraestructura\Console\RevisarNombresDeClientesCommand;
use App\Dominios\Solicitudes\Infraestructura\Console\VigilarPlazosDelTrabajoCommand;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Solicitudes` (especificación del marketplace §4.1 y §4.2,
 * ADR 0027 y 0036). Aloja al cliente, los terrenos y la solicitud
 * de servicio con su máquina de estados.
 */
final class SolicitudesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(EstadoDeClienteDesdeConducta::class, 'indicadores.estados');
        $this->app->tag(AccionesParaElIndicador::class, 'indicadores.acciones');
        $this->app->tag(DirectorioDeClientes::class, 'indicadores.directorios');
        // Eliminación de cuenta (ADR 0047): lo que este módulo aporta; Seguridad lo recibe por tag.
        $this->app->tag(EliminacionDeCliente::class, 'eliminacion.participantes');
        $this->app->tag(EliminacionDeAvances::class, 'eliminacion.participantes');
        $this->app->tag(EliminacionDeMotivosDeRescision::class, 'eliminacion.participantes');

        $this->app->bind(TrabajosParaPanel::class, TrabajosParaPanelEloquent::class);
        $this->app->bind(TrabajosAbiertosDeEquipos::class, TrabajosAbiertosDeEquiposEloquent::class);
        $this->app->bind(LecturaUbicaciones::class, LecturaUbicacionesEloquent::class);
        $this->app->bind(LecturaParaPreferentes::class, LecturaParaPreferentesEloquent::class);
        $this->app->bind(LecturaCultivos::class, LecturaCultivosEloquent::class);
        $this->app->bind(LecturaServiciosDelProveedor::class, LecturaServiciosDelProveedorEloquent::class);
        $this->app->bind(LecturaContextoSolicitudes::class, LecturaContextoSolicitudesEloquent::class);
        $this->app->bind(LecturaMapaDeSolicitudes::class, LecturaMapaDeSolicitudesEloquent::class);
        $this->app->bind(LecturaMercado::class, LecturaMercadoEloquent::class);
        $this->app->bind(PasosDeSolicitud::class, PasosDeSolicitudPorMaquina::class);
        $this->app->bind(LecturaTrabajosTerminados::class, LecturaTrabajosTerminadosEloquent::class);
        $this->app->bind(LecturaServicios::class, LecturaServiciosEloquent::class);
        $this->app->bind(CierreDeServicios::class, CierreDeServiciosEloquent::class);
        $this->app->bind(ResolucionDeServicio::class, ResolucionDeServicioPorMaquina::class);
        $this->app->bind(RetencionDeAvances::class, EliminacionDeAvances::class);
        $this->app->bind(ReputacionDeClientes::class, ReputacionDeClientePorSolicitudes::class);
        $this->app->bind(LecturaEstadoDeCliente::class, LecturaEstadoDeClienteEloquent::class);
        $this->app->bind(LecturaDeDatosPropiosDelCliente::class, LecturaDeDatosPropiosDelClienteEloquent::class);
        $this->app->bind(EscrituraDeDatosPropiosDelCliente::class, EscrituraDeDatosPropiosDelClienteEloquent::class);
        $this->app->bind(LecturaDeFichaDeCliente::class, LecturaDeFichaDeClienteEloquent::class);
        // `Verificacion` resuelve el sujeto de verificación de una cuenta de cliente por acá (ADR 0100, F-C): nunca por `ClienteDeLaCuenta` (es de `Aplicacion`).
        $this->app->bind(FichaDeCuentaCliente::class, FichaDeCuentaClienteEloquent::class);

        // Buscador global (`busqueda.proveedores`): el agregador de Seguridad
        // no conoce estas clases, las recibe por tag.
        $this->app->tag(BusquedaClientes::class, 'busqueda.proveedores');
    }

    public function boot(): void
    {
        // El indicador (ADR 0111) marca las suspendidas: se recalcula cuando cambia el estado.
        Cliente::saved(static function (Cliente $sujeto): void {
            $id = $sujeto->id;
            RefrescoAlGuardar::despues(static fn (IndicadoresDeCuentas $i) => $i->refrescarEntidad('cliente', $id));
        });
        View::addNamespace('solicitudes', app_path('Dominios/Solicitudes/Infraestructura/Http/Views'));

        // ADR 0100, punto D.14: el cliente reenvía solo a revisión al completar sus documentos, igual que el
        // proveedor y el operador (ver `ProveedoresServiceProvider`). `Verificacion` no conoce esta regla: solo
        // anuncia que el sujeto terminó de subir.
        Event::listen(function (DocumentosDeSujetoActualizados $evento): void {
            if ($evento->sujetoTipo !== 'cliente') {
                return;
            }

            app(ReenviarClienteSiEstaCompleto::class)->ejecutar($evento->sujetoId, $evento->actorUsuarioId);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RecordarDocumentosDeClientesCommand::class, VigilarPlazosDelTrabajoCommand::class, RevisarNombresDeClientesCommand::class]);
        }
    }
}
