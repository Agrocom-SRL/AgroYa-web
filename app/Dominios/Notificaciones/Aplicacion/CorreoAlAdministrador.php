<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\CorreoPendiente;
use App\Dominios\Notificaciones\Infraestructura\Jobs\EnviarCorreoAlAdministrador;
use App\Dominios\Seguridad\Contratos\CuentasDeRevisionDeTiendas;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Anota lo que el administrador tiene que saber por correo (ADR 0110) y encola el envío. Solo los avisos que ya van al rol
 * administrador y son de algo por revisar o atender. Lo que una cuenta manda a revisión se junta por cuenta durante unos
 * minutos; el resto sale de inmediato. No guarda datos personales: el nombre se lee al enviar.
 */
final class CorreoAlAdministrador
{
    public const int MINUTOS_DE_ESPERA = 5;

    /** Lo que se agrupa por cuenta: lo que la persona manda a revisión. */
    private const array DE_REVISION = [TipoNotificacion::DocumentosPorRevisar, TipoNotificacion::DronPorRevisar, TipoNotificacion::SujetoReenviado];

    /** Lo que, hecho por el personal desde el panel, no necesita correo. */
    private const array DE_LA_PERSONA = [
        TipoNotificacion::ClienteRegistrado, TipoNotificacion::ProveedorRegistrado, TipoNotificacion::CambioDeDatosSolicitado, ...self::DE_REVISION,
    ];

    private const array CON_CORREO = [
        ...self::DE_LA_PERSONA,
        TipoNotificacion::TicketCreado, TipoNotificacion::TicketConRespuesta, TipoNotificacion::TicketReabierto,
        TipoNotificacion::ReclamoAbierto, TipoNotificacion::ReclamoConRespuesta, TipoNotificacion::ReclamoApelado,
        TipoNotificacion::ReporteDelChatAbierto, TipoNotificacion::CalificacionReportada,
        TipoNotificacion::RestriccionPropuesta, TipoNotificacion::EvidenciaRecibida,
        TipoNotificacion::EliminacionFallida,
    ];

    public function __construct(
        private readonly LecturaConfiguracion $configuracion,
        private readonly CuentasDeRevisionDeTiendas $deRevision,
    ) {}

    public function anotar(NotificacionArmada $armada, ?int $cuentaAutenticada): void
    {
        try {
            if (! $this->corresponde($armada)) {
                return;
            }

            $actor = $armada->actorUsuarioId ?? $cuentaAutenticada;

            if ($actor !== null && $this->deRevision->incluye($actor)) {
                return;
            }

            $agrupa = $actor !== null && in_array($armada->tipo, self::DE_REVISION, true);
            $clave = $armada->claveDeCorreo ?? $armada->claveEvento;
            $grupo = $agrupa ? "revision:{$actor}" : $clave;

            if (CorreoPendiente::withTrashed()->where('clave', $clave)->exists()) {
                return;
            }

            // Transacción propia: un choque de unicidad no arrastra la de afuera; cae al `catch` de abajo.
            DB::transaction(static fn (): CorreoPendiente => CorreoPendiente::create([
                'clave' => $clave,
                'grupo' => $grupo,
                'tipo' => $armada->tipo->value,
                'actor_usuario_id' => $actor,
                'recurso_tipo' => $armada->recurso->value,
                'recurso_id' => $armada->recursoId,
            ]));

            $envio = EnviarCorreoAlAdministrador::dispatch($grupo);

            if ($agrupa) {
                $envio->delay(now()->addMinutes(self::MINUTOS_DE_ESPERA));
            }

            // Se despacha al soltar la variable: dentro del `try`, así un fallo de la cola no llega a quien registra o sube.
            unset($envio);
        } catch (Throwable $excepcion) {
            report($excepcion);
        }
    }

    public function activado(): bool
    {
        return $this->configuracion->valor('correo.avisos_activos') !== '0';
    }

    private function corresponde(NotificacionArmada $armada): bool
    {
        if (! $this->activado() || ! in_array($armada->tipo, self::CON_CORREO, true)) {
            return false;
        }

        if (in_array($armada->tipo, self::DE_LA_PERSONA, true) && Auth::guard('interno')->check()) {
            return false;
        }

        $alAdministrador = Destinatario::rol(RolDestinatario::Administrador);

        return in_array($alAdministrador, $armada->destinatarios, false);
    }
}
