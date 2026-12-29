<?php

namespace App\Dominios\Notificaciones\Infraestructura;

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Notificaciones\Aplicacion\DestinatariosDeAvisos;
use App\Dominios\Notificaciones\Aplicacion\EliminacionDeNotificaciones;
use App\Dominios\Notificaciones\Aplicacion\ObtenerPreferenciasDeAvisosDeUsuario;
use App\Dominios\Notificaciones\Aplicacion\PreferenciasDeAvisos;
use App\Dominios\Notificaciones\Aplicacion\RedactarAvisos;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaAvisoDeCuenta;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaAvisoDeNegociacion;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaAvisoDeSujeto;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaCalificacionRegistrada;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaCalificacionReportada;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaCambioDeDatosResuelto;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaCambioDeDatosSolicitado;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaClienteConAviso;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaClienteRegistrado;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaDocumentoPorVencer;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaDocumentoRechazado;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaDocumentosPorRevisar;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaDocumentoVencido;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaDronEnviadoARevision;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaEliminacionDeCuentaFallida;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaEstadoDeAprobacionCambiado;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaMensajeDelAdministrador;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaProveedorRegistrado;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReclamoAbierto;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReclamoApelado;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReclamoConRespuesta;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReclamoRespondido;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReclamoResuelto;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReporteDelChatAbierto;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReporteDelChatRevisado;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaTicketConRespuesta;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaTicketCreado;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaTicketReabierto;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaTicketRespondido;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaTrabajoCerrado;
use App\Dominios\Notificaciones\Aplicacion\ReglasDeNotificacion;
use App\Dominios\Notificaciones\Contratos\EnviadorDePush;
use App\Dominios\Notificaciones\Contratos\LecturaDestinatariosDeAvisosPorCorreo;
use App\Dominios\Notificaciones\Contratos\LecturaNotificaciones;
use App\Dominios\Notificaciones\Contratos\LecturaPreferenciasDeAvisosDeUsuario;
use App\Dominios\Notificaciones\Contratos\PreferenciasDeCategorias;
use App\Dominios\Notificaciones\Contratos\RedaccionDeAvisos;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Console\ReintentarCorreosAlAdministradorCommand;
use App\Dominios\Notificaciones\Infraestructura\Fcm\CredencialFcm;
use App\Dominios\Notificaciones\Infraestructura\Fcm\EnviadorDePushFcm;
use App\Dominios\Seguridad\Contratos\Eventos\SesionDeDispositivoRevocada;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Cablea el motor de notificaciones (tarea 141, ADR 0025).
 *
 * `register()` junta las reglas por tag (sumar un aviso es escribir su regla y
 * taggearla acá), arma el registro que las indexa por evento y enlaza el
 * contrato de lectura de la campana. `boot()` registra el listener genérico
 * UNA vez por cada evento que tiene regla: un solo listener sirve a todos.
 *
 * Las vistas de la campana no viven en un namespace propio: la molécula
 * `notifications-menu` es del catálogo del panel y recibe ya armados los datos.
 */
final class NotificacionesServiceProvider extends ServiceProvider
{
    /** @var list<class-string<ReglaNotificacion>> */
    private const array REGLAS = [
        ReglaTrabajoCerrado::class,
        ReglaAvisoDeNegociacion::class,
        ReglaAvisoDeCuenta::class,
        ReglaAvisoDeSujeto::class,
        ReglaEstadoDeAprobacionCambiado::class,
        ReglaDocumentoPorVencer::class,
        ReglaDocumentoVencido::class,
        ReglaDocumentoRechazado::class,
        ReglaProveedorRegistrado::class,
        ReglaCalificacionRegistrada::class,
        ReglaCalificacionReportada::class,
        ReglaReclamoAbierto::class,
        ReglaReclamoResuelto::class,
        ReglaReclamoApelado::class,
        ReglaReclamoRespondido::class,
        ReglaReporteDelChatRevisado::class,
        ReglaClienteConAviso::class,
        ReglaTicketCreado::class,
        ReglaCambioDeDatosResuelto::class,
        ReglaMensajeDelAdministrador::class,
        ReglaTicketRespondido::class,
        ReglaTicketConRespuesta::class,
        ReglaClienteRegistrado::class,
        ReglaDocumentosPorRevisar::class,
        ReglaDronEnviadoARevision::class,
        ReglaCambioDeDatosSolicitado::class,
        ReglaReclamoConRespuesta::class,
        ReglaReporteDelChatAbierto::class,
        ReglaEliminacionDeCuentaFallida::class,
        ReglaTicketReabierto::class,
    ];

    public function register(): void
    {
        // Eliminación de cuenta (ADR 0047): se borran los avisos y los tokens de push; Seguridad lo recibe por tag.
        $this->app->tag(EliminacionDeNotificaciones::class, 'eliminacion.participantes');

        $this->app->bind(RedaccionDeAvisos::class, RedactarAvisos::class);
        $this->app->bind(LecturaDestinatariosDeAvisosPorCorreo::class, DestinatariosDeAvisos::class);

        $this->app->tag(self::REGLAS, 'notificaciones.reglas');

        $this->app->singleton(
            ReglasDeNotificacion::class,
            static fn ($app): ReglasDeNotificacion => new ReglasDeNotificacion($app->tagged('notificaciones.reglas')),
        );

        $this->app->bind(LecturaNotificaciones::class, LecturaNotificacionesEloquent::class);
        $this->app->bind(LecturaPreferenciasDeAvisosDeUsuario::class, ObtenerPreferenciasDeAvisosDeUsuario::class);
        $this->app->bind(PreferenciasDeCategorias::class, PreferenciasDeAvisos::class);
        // Con credencial de Firebase en el entorno el envío es real; sin ella (local, CI) es un no-op registrado (ADR 0059).
        $this->app->singleton(EnviadorDePush::class, static function (): EnviadorDePush {
            try {
                $credencial = CredencialFcm::desdeConfiguracion(config('fcm.credenciales'), config('fcm.proyecto'));
            } catch (InvalidArgumentException $excepcion) {
                // Credencial mal puesta: se reporta (el mensaje no lleva su contenido) y el push queda apagado, no la API.
                report($excepcion);
                $credencial = null;
            }

            return $credencial === null ? new EnviadorDePushNulo : new EnviadorDePushFcm($credencial);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ReintentarCorreosAlAdministradorCommand::class]);
        }

        View::addNamespace('notificaciones', app_path('Dominios/Notificaciones/Infraestructura/Http/Views'));

        // Un aparato = una sesión: al revocarse la sesión se borra su token de push.
        Event::listen(SesionDeDispositivoRevocada::class, RetirarPushDeSesion::class);

        // Una solicitud que deja de ser ofertable se retira de la bandeja de quienes recibieron su aviso (silencioso, sin push).
        Event::listen(EstadoDeSolicitudCambio::class, RetirarAvisosAlDejarDeSerOfertable::class);

        // La aprobación, la espera o los documentos de la cuenta cambiaron: se anuncia en vivo a la app que la tiene abierta (ADR 0066).
        Event::listen(EstadoDeCuentaCambio::class, EmitirCuentaActualizada::class);

        foreach ($this->app->make(ReglasDeNotificacion::class)->eventos() as $evento) {
            Event::listen($evento, EntregarNotificacionDelEvento::class);
        }
    }
}
