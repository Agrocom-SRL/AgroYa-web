<?php

namespace App\Dominios\Negociacion\Infraestructura;

use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\RefrescoAlGuardar;
use App\Dominios\Negociacion\Aplicacion\AccionesParaElIndicador;
use App\Dominios\Negociacion\Aplicacion\AnunciadorDeCambios;
use App\Dominios\Negociacion\Aplicacion\CerrarOfertasVigentes;
use App\Dominios\Negociacion\Aplicacion\EliminacionDeNegociaciones;
use App\Dominios\Negociacion\Aplicacion\HechosParaElIndicador;
use App\Dominios\Negociacion\Aplicacion\ObtenerPreferenciasDelOperador;
use App\Dominios\Negociacion\Aplicacion\UnTrabajoALaVez;
use App\Dominios\Negociacion\Contratos\AnunciarCambioDeSolicitud;
use App\Dominios\Negociacion\Contratos\CerrarOfertasPorCambioDeSolicitud;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Negociacion\Contratos\Eventos\MensajeDelChatCreado;
use App\Dominios\Negociacion\Contratos\LecturaNegociacionParaPanel;
use App\Dominios\Negociacion\Contratos\LecturaPreferenciasDelOperador;
use App\Dominios\Negociacion\Contratos\OfertasAbiertasDeEquipos;
use App\Dominios\Negociacion\Contratos\OfertasVigentesPorSolicitud;
use App\Dominios\Negociacion\Contratos\TrabajoEnMarcha;
use App\Dominios\Negociacion\Infraestructura\Console\AvanzarOleadasDeAvisosCommand;
use App\Dominios\Negociacion\Infraestructura\Console\ProcesarNegociacionCommand;
use App\Dominios\Negociacion\Infraestructura\Console\PurgarRetencionDeServiciosCommand;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarAvanceDelTrabajo;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarCambioDePrecio;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarFinalizacion;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarNuevaSolicitud;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarSolicitudEditada;
use App\Dominios\Negociacion\Infraestructura\Oyentes\CerrarNegociacionPorCancelacion;
use App\Dominios\Negociacion\Infraestructura\Oyentes\CerrarNegociacionPorRescision;
use App\Dominios\Negociacion\Infraestructura\Oyentes\DifundirEnVivo;
use App\Dominios\Negociacion\Infraestructura\Oyentes\RegistrarEventoEnElChat;
use App\Dominios\Solicitudes\Contratos\Eventos\AvancesDelTrabajoCambiaron;
use App\Dominios\Solicitudes\Contratos\Eventos\PrecioPropuestoCambiado;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudCancelada;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudEditada;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizada;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Negociacion` (`docs/especificacion/negociacion-contrato.md`): ofertas y
 * contraofertas, adjudicación, seguimiento con fotos, mensajes, ubicación del operador, mapa
 * de solicitudes abiertas y preferencias de aviso. Reacciona a los hechos de `Solicitudes`
 * por eventos de dominio (abrir, cancelar, cambiar el precio) y habla con los demás módulos
 * solo por sus contratos.
 */
final class NegociacionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(AccionesParaElIndicador::class, 'indicadores.acciones');
        $this->app->tag(HechosParaElIndicador::class, 'indicadores.hechos');
        // Eliminación de cuenta (ADR 0047): lo que este módulo aporta; Seguridad lo recibe por tag.
        $this->app->tag(EliminacionDeNegociaciones::class, 'eliminacion.participantes');

        $this->app->bind(AnunciarCambioDeSolicitud::class, AnunciadorDeCambios::class);
        $this->app->bind(CerrarOfertasPorCambioDeSolicitud::class, CerrarOfertasVigentes::class);
        $this->app->bind(LecturaNegociacionParaPanel::class, LecturaNegociacionParaPanelEloquent::class);
        $this->app->bind(LecturaPreferenciasDelOperador::class, ObtenerPreferenciasDelOperador::class);
        $this->app->bind(OfertasVigentesPorSolicitud::class, OfertasVigentesPorSolicitudEloquent::class);
        $this->app->bind(TrabajoEnMarcha::class, UnTrabajoALaVez::class);
        $this->app->bind(OfertasAbiertasDeEquipos::class, OfertasAbiertasDeEquiposEloquent::class);
    }

    public function boot(): void
    {
        Reporte::saved(static function (Reporte $reporte): void {
            $usuarioId = $reporte->reportado_usuario_id;
            if ($usuarioId !== null) {
                RefrescoAlGuardar::despues(static fn (IndicadoresDeCuentas $i) => $i->refrescar($usuarioId));
            }
        });
        Event::listen(SolicitudAbierta::class, AvisarNuevaSolicitud::class);
        Event::listen(SolicitudCancelada::class, CerrarNegociacionPorCancelacion::class);
        Event::listen(SolicitudRescindida::class, CerrarNegociacionPorRescision::class);
        Event::listen(SolicitudFinalizada::class, AvisarFinalizacion::class);
        Event::listen(AvancesDelTrabajoCambiaron::class, AvisarAvanceDelTrabajo::class);
        Event::listen(PrecioPropuestoCambiado::class, AvisarCambioDePrecio::class);
        Event::listen(SolicitudEditada::class, AvisarSolicitudEditada::class);
        Event::listen(AvisoDeNegociacion::class, RegistrarEventoEnElChat::class);
        Event::listen(EstadoDeSolicitudCambio::class, [DifundirEnVivo::class, 'alCambiarLaSolicitud']);
        Event::listen(MensajeDelChatCreado::class, [DifundirEnVivo::class, 'alCrearseUnMensaje']);

        View::addNamespace('negociacion', app_path('Dominios/Negociacion/Infraestructura/Http/Views'));

        if ($this->app->runningInConsole()) {
            $this->commands([AvanzarOleadasDeAvisosCommand::class, ProcesarNegociacionCommand::class, PurgarRetencionDeServiciosCommand::class]);
        }
    }
}
