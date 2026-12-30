<?php

namespace App\Dominios\Notificaciones\Dominio;

/**
 * Catálogo cerrado de avisos que el motor sabe repartir (ADR 0025). Cada
 * valor es un hecho de negocio con su propia regla en `Aplicacion/Reglas/`;
 * el valor viaja tal cual a `ntf_notificaciones.tipo` (con su CHECK en
 * MariaDB) y arma la clave del texto: un aviso nuevo es un caso acá, una
 * regla y una línea en `lang/es/notificaciones.php`.
 *
 * `ejecucion_iniciada`, `precio_final_confirmado` y `solicitud_reabierta` ya no se
 * emiten (ADR 0052: la ejecución salió de la API); se conservan para poder leer los avisos ya entregados.
 * `avance_registrado` volvió con las fotos de avance (ADR 0104); los avisos viejos, con porcentaje, se leen de `anterior`.
 *
 * El texto NO se guarda armado: se guardan los `parametros` y se traduce al
 * mirar, así el aviso sigue el idioma de quien lo lee.
 */
enum TipoNotificacion: string
{
    case TrabajoCerrado = 'trabajo_cerrado';
    case SujetoAprobado = 'sujeto_aprobado';
    case SujetoRechazado = 'sujeto_rechazado';
    case SujetoSuspendido = 'sujeto_suspendido';
    case SujetoRehabilitado = 'sujeto_rehabilitado';
    case SujetoDadoDeBaja = 'sujeto_dado_de_baja';
    case SujetoReenviado = 'sujeto_reenviado';
    case DocumentoPorVencer = 'documento_por_vencer';
    case DocumentoVencido = 'documento_vencido';
    case ProveedorRegistrado = 'proveedor_registrado';
    case OfertaCreada = 'oferta_creada';
    case OfertaVencida = 'oferta_vencida';
    case OfertaRetirada = 'oferta_retirada';
    case SolicitudAsignada = 'solicitud_asignada';
    case SolicitudReasignada = 'solicitud_reasignada';
    case SolicitudSinProveedor = 'solicitud_sin_proveedor';
    case ProveedorSancionado = 'proveedor_sancionado';
    case SolicitudCompletada = 'solicitud_completada';
    case CalificacionRegistrada = 'calificacion_registrada';
    case CalificacionReportada = 'calificacion_reportada';
    case ReclamoAbierto = 'reclamo_abierto';
    case ReclamoResuelto = 'reclamo_resuelto';
    case ReclamoApelado = 'reclamo_apelado';
    case ReclamoRespondido = 'reclamo_respondido';
    case ReporteRevisado = 'reporte_revisado';
    case ClienteConAviso = 'cliente_con_aviso';
    case PublicacionLimitada = 'publicacion_limitada';
    case EquipoEnCamino = 'equipo_en_camino';
    case SolicitudEjecutada = 'solicitud_ejecutada';
    case NuevaSolicitudAbierta = 'nueva_solicitud_abierta';
    case OfertaRecibida = 'oferta_recibida';
    case PrecioCambiado = 'precio_cambiado';
    case SolicitudEditada = 'solicitud_editada';
    case SolicitudAdjudicada = 'solicitud_adjudicada';
    case SolicitudReabierta = 'solicitud_reabierta';
    case EjecucionIniciada = 'ejecucion_iniciada';
    case AvanceRegistrado = 'avance_registrado';
    case SolicitudFinalizada = 'solicitud_finalizada';
    case MensajeNuevo = 'mensaje_nuevo';
    case PrecioFinalConfirmado = 'precio_final_confirmado';
    case SolicitudRescindida = 'solicitud_rescindida';
    case SolicitudRepublicada = 'solicitud_republicada';
    case TicketCreado = 'ticket_creado';
    case TicketRespondido = 'ticket_respondido';
    case TicketConRespuesta = 'ticket_con_respuesta';
    case TrabajoIniciado = 'trabajo_iniciado';
    case ReprogramacionPropuesta = 'reprogramacion_propuesta';
    case ReprogramacionResuelta = 'reprogramacion_resuelta';
    case RescisionMutuaPropuesta = 'rescision_mutua_propuesta';
    case RescisionMutuaResuelta = 'rescision_mutua_resuelta';
    case InicioVencido = 'inicio_vencido';
    case PenalizacionResuelta = 'penalizacion_resuelta';
    case EvidenciaRecibida = 'evidencia_recibida';
    case ReincidenciaAviso = 'reincidencia_aviso';
    case RestriccionPropuesta = 'restriccion_propuesta';
    case RestriccionAplicada = 'restriccion_aplicada';
    case RestriccionLevantada = 'restriccion_levantada';
    case VerificacionRechazada = 'verificacion_rechazada';
    case OfertaRechazada = 'oferta_rechazada';
    case OfertaRetiradaPorAutor = 'oferta_retirada_por_autor';
    case SolicitudCancelada = 'solicitud_cancelada';
    case OfertaNoAdjudicada = 'oferta_no_adjudicada';
    /** Al cliente: una oferta se retiró sola y no se dice por qué (ADR 0118). */
    case OperadorNoDisponible = 'operador_no_disponible';
    case CuentaEnEspera = 'cuenta_en_espera';
    case CuentaFueraDeEspera = 'cuenta_fuera_de_espera';
    case DocumentosPendientes = 'documentos_pendientes';
    /** El sistema cambió su dron principal porque el anterior dejó de estar aprobado (ADR 0105). */
    case DronPrincipalCambiado = 'dron_principal_cambiado';
    case CambioDeDatosAprobado = 'cambio_de_datos_aprobado';
    case CambioDeDatosRechazado = 'cambio_de_datos_rechazado';

    case MensajeDelAdministrador = 'mensaje_del_administrador';
    /** Avisos al administrador de lo que entra a revisión (ADR 0110). */
    case ClienteRegistrado = 'cliente_registrado';
    case DocumentosPorRevisar = 'documentos_por_revisar';
    case DronPorRevisar = 'dron_por_revisar';
    case CambioDeDatosSolicitado = 'cambio_de_datos_solicitado';
    case ReclamoConRespuesta = 'reclamo_con_respuesta';
    case ReporteDelChatAbierto = 'reporte_del_chat_abierto';
    case TicketReabierto = 'ticket_reabierto';
    /** Aviso de operación: una eliminación de cuenta vencida no se pudo ejecutar. */
    case EliminacionFallida = 'eliminacion_fallida';

    /** Nombre del ícono de Material Symbols que rotula el aviso en la campana. */
    public function icono(): string
    {
        return match ($this) {
            self::TrabajoCerrado => 'task_alt',
            self::SujetoAprobado, self::SujetoRehabilitado => 'verified',
            self::SujetoRechazado => 'cancel',
            self::SujetoSuspendido, self::SujetoDadoDeBaja => 'block',
            self::SujetoReenviado, self::ProveedorRegistrado => 'pending_actions',
            self::DocumentoPorVencer => 'event_upcoming',
            self::DocumentoVencido => 'event_busy',
            self::OfertaCreada => 'campaign',
            self::OfertaVencida, self::OfertaRetirada => 'timer_off',
            self::SolicitudAsignada => 'handshake',
            self::SolicitudReasignada => 'sync_alt',
            self::SolicitudSinProveedor => 'person_off',
            self::ProveedorSancionado => 'gavel',
            self::SolicitudCompletada => 'task_alt',
            self::CalificacionRegistrada => 'star',
            self::CalificacionReportada => 'flag',
            self::ReclamoAbierto => 'report',
            self::ReclamoResuelto => 'balance',
            self::ReclamoApelado => 'undo',
            self::ReclamoRespondido => 'mark_chat_read',
            self::ReporteRevisado => 'verified_user',
            self::ClienteConAviso, self::PublicacionLimitada => 'person_alert',
            self::EquipoEnCamino => 'local_shipping',
            self::SolicitudEjecutada => 'fact_check',
            self::NuevaSolicitudAbierta => 'map',
            self::OfertaRecibida, self::PrecioCambiado => 'request_quote',
            self::SolicitudEditada => 'edit_note',
            self::SolicitudAdjudicada => 'handshake',
            self::SolicitudReabierta => 'sync_alt',
            self::EjecucionIniciada => 'flight_takeoff',
            self::AvanceRegistrado => 'photo_camera',
            self::SolicitudFinalizada => 'task_alt',
            self::MensajeNuevo => 'chat',
            self::PrecioFinalConfirmado => 'price_check',
            self::SolicitudRescindida, self::SolicitudRepublicada => 'event_busy',
            self::TicketCreado, self::TicketConRespuesta => 'support_agent',
            self::TicketRespondido => 'mark_chat_read',
            self::TrabajoIniciado => 'flight_takeoff',
            self::ReprogramacionPropuesta => 'event_repeat',
            self::ReprogramacionResuelta => 'event_available',
            self::RescisionMutuaPropuesta => 'handshake',
            self::RescisionMutuaResuelta => 'handshake',
            self::InicioVencido => 'event_busy',
            self::PenalizacionResuelta => 'balance',
            self::EvidenciaRecibida => 'fact_check',
            self::ReincidenciaAviso => 'warning',
            self::RestriccionPropuesta => 'gavel',
            self::RestriccionAplicada => 'block',
            self::RestriccionLevantada => 'lock_open',
            self::VerificacionRechazada => 'no_photography',
            self::OfertaRechazada, self::OfertaRetiradaPorAutor, self::OfertaNoAdjudicada => 'timer_off',
            self::OperadorNoDisponible => 'person_off',
            self::SolicitudCancelada => 'event_busy',
            self::CuentaEnEspera => 'pause_circle',
            self::CuentaFueraDeEspera => 'play_circle',
            self::DocumentosPendientes => 'upload_file',
            self::DronPrincipalCambiado => 'flight',
            self::CambioDeDatosAprobado => 'how_to_reg',
            self::CambioDeDatosRechazado => 'person_cancel',
            self::MensajeDelAdministrador => 'mail',
            self::ClienteRegistrado => 'pending_actions',
            self::DocumentosPorRevisar => 'upload_file',
            self::DronPorRevisar => 'flight',
            self::CambioDeDatosSolicitado => 'pending_actions',
            self::ReclamoConRespuesta => 'report',
            self::ReporteDelChatAbierto => 'flag',
            self::TicketReabierto => 'support_agent',
            self::EliminacionFallida => 'error',
        };
    }

    /** Clave de `lang/es/notificaciones.php` del texto del aviso. */
    public function claveDeTitulo(): string
    {
        return "notificaciones.titulo.{$this->value}";
    }
}
