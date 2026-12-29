<?php

namespace App\Dominios\Notificaciones\Dominio;

/**
 * Canal de notificación del sistema operativo (id del canal de Android y categoría de iOS) al que pertenece un aviso
 * que sale por push (ADR 0059). Los valores son contrato con las apps: cada app crea sus canales con estos ids.
 */
enum CanalPush: string
{
    /** Oleadas de solicitudes nuevas. */
    case NuevasSolicitudes = 'nuevas_solicitudes';

    /** Ofertas, negociación y el estado de la solicitud: adjudicación, cancelación, cierre y rescisión. */
    case Ofertas = 'ofertas';

    /** Chat con la otra parte. */
    case Mensajes = 'mensajes';

    /** Lo demás: cuenta, trabajo, soporte, reclamos y reportes del chat (no hay un canal propio de reclamos ni de soporte). */
    case Cuenta = 'cuenta';

    /**
     * Canal de un tipo de aviso, o `null` si ese aviso no sale por push (solo vive en la campana).
     * Es la lista cerrada de lo que avisa el push: un aviso nuevo no sale hasta que se agrega acá. La categoría fina que la persona
     * enciende o apaga es {@see CategoriaDeAviso}; esta es la categoría vieja y estable (`data.canal`) y no cambia.
     */
    public static function deTipo(TipoNotificacion $tipo): ?self
    {
        return match ($tipo) {
            TipoNotificacion::NuevaSolicitudAbierta => self::NuevasSolicitudes,
            TipoNotificacion::OfertaRecibida, TipoNotificacion::PrecioCambiado,
            TipoNotificacion::OfertaRetirada, TipoNotificacion::OfertaVencida,
            TipoNotificacion::OfertaRechazada, TipoNotificacion::OfertaRetiradaPorAutor,
            TipoNotificacion::OfertaNoAdjudicada, TipoNotificacion::OfertaCreada,
            TipoNotificacion::OperadorNoDisponible,
            TipoNotificacion::SolicitudCancelada, TipoNotificacion::SolicitudAdjudicada,
            TipoNotificacion::SolicitudFinalizada, TipoNotificacion::SolicitudRescindida,
            TipoNotificacion::SolicitudRepublicada,
            TipoNotificacion::SolicitudSinProveedor, TipoNotificacion::SolicitudAsignada,
            TipoNotificacion::SolicitudReasignada, TipoNotificacion::SolicitudReabierta,
            TipoNotificacion::SolicitudEditada => self::Ofertas,
            TipoNotificacion::MensajeNuevo => self::Mensajes,
            TipoNotificacion::TrabajoIniciado, TipoNotificacion::AvanceRegistrado, TipoNotificacion::ReprogramacionPropuesta,
            TipoNotificacion::ReprogramacionResuelta, TipoNotificacion::RescisionMutuaPropuesta,
            TipoNotificacion::RescisionMutuaResuelta, TipoNotificacion::InicioVencido,
            TipoNotificacion::PenalizacionResuelta, TipoNotificacion::ReincidenciaAviso,
            TipoNotificacion::RestriccionAplicada, TipoNotificacion::RestriccionLevantada,
            TipoNotificacion::TicketRespondido, TipoNotificacion::CalificacionRegistrada,
            TipoNotificacion::SujetoAprobado, TipoNotificacion::SujetoRechazado,
            TipoNotificacion::SujetoSuspendido, TipoNotificacion::SujetoRehabilitado,
            TipoNotificacion::DocumentoPorVencer, TipoNotificacion::DocumentoVencido,
            TipoNotificacion::CuentaEnEspera, TipoNotificacion::CuentaFueraDeEspera,
            TipoNotificacion::DocumentosPendientes, TipoNotificacion::DronPrincipalCambiado, TipoNotificacion::CambioDeDatosAprobado,
            TipoNotificacion::CambioDeDatosRechazado, TipoNotificacion::MensajeDelAdministrador, TipoNotificacion::ReclamoAbierto,
            TipoNotificacion::ReclamoResuelto, TipoNotificacion::ReclamoApelado,
            TipoNotificacion::ReclamoRespondido, TipoNotificacion::ReporteRevisado => self::Cuenta,
            default => null,
        };
    }
}
