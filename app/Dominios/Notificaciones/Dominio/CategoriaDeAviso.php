<?php

namespace App\Dominios\Notificaciones\Dominio;

/**
 * Categoría de aviso que la persona puede encender o apagar (ADR 0072): cada tipo de aviso pertenece a una sola. Es la
 * unidad de los canales de notificación del sistema operativo (id del canal de Android y categoría de iOS) y de las
 * preferencias de la cuenta. Los valores son contrato con las apps: la app crea un canal por categoría con estos ids.
 *
 * Es más fina que {@see CanalPush}, que sigue siendo la categoría vieja y estable (`data.canal`, filtro de «marcar como
 * leídas») y la lista de lo que sale por push. Una categoría apagada solo calla el push; el aviso sigue en
 * la campana. Un tipo de aviso nuevo debe agregarse a {@see self::deTipo()}: la prueba de mapeo falla si se olvida.
 */
enum CategoriaDeAviso: string
{
    case NuevasSolicitudes = 'nuevas_solicitudes';
    case OfertasRecibidas = 'ofertas_recibidas';
    case EstadoDeMisOfertas = 'estado_de_mis_ofertas';
    case CambiosDeSolicitud = 'cambios_de_solicitud';
    case Adjudicacion = 'adjudicacion';
    case Cancelaciones = 'cancelaciones';
    case Rescisiones = 'rescisiones';
    case Mensajes = 'mensajes';
    case Trabajo = 'trabajo';
    case Cuenta = 'cuenta';
    case Soporte = 'soporte';

    public const string ROL_CLIENTE = 'cliente';

    public const string ROL_OPERADOR = 'operador';

    /** Categoría de un tipo de aviso. Total: todo tipo tiene una (la prueba de mapeo lo exige). */
    public static function deTipo(TipoNotificacion $tipo): self
    {
        return match ($tipo) {
            TipoNotificacion::NuevaSolicitudAbierta => self::NuevasSolicitudes,
            TipoNotificacion::OfertaRecibida, TipoNotificacion::OfertaCreada, TipoNotificacion::OperadorNoDisponible => self::OfertasRecibidas,
            TipoNotificacion::OfertaRechazada, TipoNotificacion::OfertaRetiradaPorAutor, TipoNotificacion::OfertaNoAdjudicada,
            TipoNotificacion::OfertaVencida, TipoNotificacion::OfertaRetirada => self::EstadoDeMisOfertas,
            TipoNotificacion::PrecioCambiado, TipoNotificacion::SolicitudEditada, TipoNotificacion::SolicitudReabierta => self::CambiosDeSolicitud,
            TipoNotificacion::SolicitudAdjudicada, TipoNotificacion::SolicitudAsignada, TipoNotificacion::SolicitudReasignada => self::Adjudicacion,
            TipoNotificacion::SolicitudCancelada, TipoNotificacion::SolicitudSinProveedor => self::Cancelaciones,
            TipoNotificacion::SolicitudRescindida, TipoNotificacion::SolicitudRepublicada, TipoNotificacion::RescisionMutuaPropuesta,
            TipoNotificacion::RescisionMutuaResuelta, TipoNotificacion::PenalizacionResuelta => self::Rescisiones,
            TipoNotificacion::MensajeNuevo => self::Mensajes,
            TipoNotificacion::TrabajoIniciado, TipoNotificacion::ReprogramacionPropuesta, TipoNotificacion::ReprogramacionResuelta,
            TipoNotificacion::InicioVencido, TipoNotificacion::SolicitudFinalizada, TipoNotificacion::SolicitudCompletada,
            TipoNotificacion::SolicitudEjecutada, TipoNotificacion::EjecucionIniciada, TipoNotificacion::AvanceRegistrado,
            TipoNotificacion::PrecioFinalConfirmado, TipoNotificacion::EquipoEnCamino, TipoNotificacion::CalificacionRegistrada,
            TipoNotificacion::TrabajoCerrado, TipoNotificacion::EvidenciaRecibida => self::Trabajo,
            TipoNotificacion::SujetoAprobado, TipoNotificacion::SujetoRechazado, TipoNotificacion::SujetoSuspendido,
            TipoNotificacion::SujetoRehabilitado, TipoNotificacion::SujetoDadoDeBaja, TipoNotificacion::SujetoReenviado,
            TipoNotificacion::DocumentoPorVencer, TipoNotificacion::DocumentoVencido, TipoNotificacion::VerificacionRechazada,
            TipoNotificacion::ProveedorRegistrado, TipoNotificacion::ProveedorSancionado, TipoNotificacion::CalificacionReportada,
            TipoNotificacion::ReclamoAbierto, TipoNotificacion::ReclamoResuelto, TipoNotificacion::ReclamoApelado,
            TipoNotificacion::ClienteConAviso, TipoNotificacion::PublicacionLimitada, TipoNotificacion::ReincidenciaAviso,
            TipoNotificacion::RestriccionPropuesta, TipoNotificacion::RestriccionAplicada, TipoNotificacion::RestriccionLevantada,
            TipoNotificacion::CuentaEnEspera, TipoNotificacion::CuentaFueraDeEspera, TipoNotificacion::DocumentosPendientes, TipoNotificacion::DronPrincipalCambiado,
            TipoNotificacion::CambioDeDatosAprobado, TipoNotificacion::CambioDeDatosRechazado, TipoNotificacion::MensajeDelAdministrador, TipoNotificacion::ClienteRegistrado, TipoNotificacion::DocumentosPorRevisar, TipoNotificacion::DronPorRevisar, TipoNotificacion::CambioDeDatosSolicitado, TipoNotificacion::EliminacionFallida => self::Cuenta,
            TipoNotificacion::TicketCreado, TipoNotificacion::TicketRespondido, TipoNotificacion::TicketConRespuesta,
            TipoNotificacion::ReclamoRespondido, TipoNotificacion::ReporteRevisado, TipoNotificacion::ReclamoConRespuesta, TipoNotificacion::ReporteDelChatAbierto, TipoNotificacion::TicketReabierto => self::Soporte,
        };
    }

    /**
     * ¿Este tipo de aviso sale por push? Los demás solo viven en la campana (los del panel de administración y los del modelo
     * anterior de ejecución, ADR 0052). La lista cerrada es {@see CanalPush::deTipo()}.
     */
    public static function saleComoPush(TipoNotificacion $tipo): bool
    {
        return CanalPush::deTipo($tipo) !== null;
    }

    /** @return list<TipoNotificacion> los tipos de aviso de la categoría */
    public function tipos(): array
    {
        return array_values(array_filter(TipoNotificacion::cases(), fn (TipoNotificacion $tipo): bool => self::deTipo($tipo) === $this));
    }

    /**
     * Roles de app a los que se les ofrece la categoría en sus preferencias (`cliente`, `operador`). Una cuenta con los dos
     * roles ve las categorías del rol con el que entró.
     *
     * @return list<string>
     */
    public function roles(): array
    {
        return match ($this) {
            self::NuevasSolicitudes => [self::ROL_OPERADOR],
            self::CambiosDeSolicitud => [self::ROL_OPERADOR],
            default => [self::ROL_CLIENTE, self::ROL_OPERADOR],
        };
    }

    /** ¿Se ofrece a este rol? */
    public function esDelRol(string $rol): bool
    {
        return in_array($rol, $this->roles(), true);
    }

    /**
     * Las categorías que se ofrecen a un rol, en el orden en que la app las muestra.
     *
     * @return list<self>
     */
    public static function delRol(string $rol): array
    {
        return array_values(array_filter(self::cases(), fn (self $categoria): bool => $categoria->esDelRol($rol)));
    }

    /**
     * Categoría crítica: el interruptor general apagado NO la calla; solo la calla su propio interruptor. Es la de la cuenta:
     * aprobación, suspensión, restricciones y documentos, que la persona necesita saber aunque haya silenciado el resto.
     */
    public function ignoraElGeneral(): bool
    {
        return $this === self::Cuenta;
    }

    /** Familia de sonido: reutiliza los cuatro sonidos propios (ADR 0068); lo demás suena con el sonido por defecto. */
    public function perfil(): PerfilSonoroPush
    {
        return match ($this) {
            self::NuevasSolicitudes => PerfilSonoroPush::NuevaSolicitud,
            self::OfertasRecibidas, self::Adjudicacion => PerfilSonoroPush::Oferta,
            self::Cancelaciones, self::Rescisiones => PerfilSonoroPush::Rescision,
            self::Mensajes => PerfilSonoroPush::Mensaje,
            self::EstadoDeMisOfertas, self::CambiosDeSolicitud, self::Trabajo, self::Cuenta, self::Soporte => PerfilSonoroPush::Cuenta,
        };
    }

    /** Id del canal de Android: uno por categoría, versionado donde el sonido o la importancia cambiaron (ADR 0068, 0072). */
    public function canalAndroid(): string
    {
        return match ($this) {
            self::NuevasSolicitudes => 'nuevas_solicitudes_v2',
            self::OfertasRecibidas => 'ofertas_v2',
            self::EstadoDeMisOfertas => 'estado_de_mis_ofertas_v1',
            self::CambiosDeSolicitud => 'cambios_de_solicitud_v1',
            self::Adjudicacion => 'adjudicacion_v1',
            self::Cancelaciones => 'cancelaciones_v1',
            self::Rescisiones => 'rescisiones_v1',
            self::Mensajes => 'mensajes_v2',
            self::Trabajo => 'trabajo_v1',
            self::Cuenta => 'cuenta',
            self::Soporte => 'soporte_v1',
        };
    }

    /** Clave de `lang/es/avisos_preferencias.php` con el título que la app muestra. */
    public function claveDeTitulo(): string
    {
        return "avisos_preferencias.categorias.{$this->value}.titulo";
    }

    public function claveDeDescripcion(): string
    {
        return "avisos_preferencias.categorias.{$this->value}.descripcion";
    }
}
