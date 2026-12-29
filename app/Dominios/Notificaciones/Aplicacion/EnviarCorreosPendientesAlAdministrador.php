<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Compartido\Aplicacion\ConfiguracionDeCorreo;
use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Correo\AvisoAlAdministrador;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\CorreoPendiente;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\LecturaUsuariosPorRol;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * Envía UN correo con lo pendiente de un grupo (ADR 0110) y lo marca. Si el envío falla, lanza y las filas quedan pendientes
 * para el reintento. Destino: los correos configurados en el panel; sin ellos, los administradores activos con correo.
 */
final class EnviarCorreosPendientesAlAdministrador
{
    public function __construct(
        private readonly LecturaConfiguracion $configuracion,
        private readonly LecturaUsuariosPorRol $usuariosPorRol,
        private readonly LecturaCuentas $cuentas,
        private readonly ConfiguracionDeCorreo $correo,
        private readonly CorreoAlAdministrador $avisos,
    ) {}

    public function ejecutar(string $grupo): void
    {
        $filas = CorreoPendiente::query()->where('grupo', $grupo)->whereNull('enviado_en')->orderBy('id')->get();
        $destinos = $filas->isEmpty() || ! $this->avisos->activado() ? [] : $this->destinos();

        if ($destinos !== []) {
            $this->correo->aplicar();
            Mail::purge();

            Notification::route('mail', $destinos)->notifyNow($this->armar($filas->all()));
        }

        $filas->each(static fn (CorreoPendiente $fila) => $fila->update(['enviado_en' => now()]));
    }

    /** @return list<string> */
    private function destinos(): array
    {
        $configurados = self::separar((string) $this->configuracion->valor('correo.avisos_destinatarios'));

        if ($configurados !== []) {
            return $configurados;
        }

        $administradores = $this->cuentas->porIds($this->usuariosPorRol->idsConRol(RolDestinatario::Administrador->value));
        $correos = [];

        foreach ($administradores as $cuenta) {
            if ($cuenta->activa && filter_var((string) $cuenta->email, FILTER_VALIDATE_EMAIL) !== false) {
                $correos[] = (string) $cuenta->email;
            }
        }

        return array_values(array_unique($correos));
    }

    /** @return list<string> */
    public static function separar(string $lista): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', $lista, -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /** @param  array<int, CorreoPendiente>  $filas */
    private function armar(array $filas): AvisoAlAdministrador
    {
        $ultima = $filas[array_key_last($filas)];
        $tipo = TipoNotificacion::from($ultima->tipo);
        $actor = $ultima->actor_usuario_id === null ? null : (int) $ultima->actor_usuario_id;
        $cuenta = $actor === null ? null : ($this->cuentas->porIds([$actor])[$actor] ?? null);

        $enviados = count(array_filter($filas, static fn (CorreoPendiente $f): bool => $f->tipo !== TipoNotificacion::SujetoReenviado->value));
        $deRevision = str_starts_with((string) $ultima->grupo, 'revision:');

        $datos = [
            'nombre' => $cuenta->nombre ?? __('correo_administrador.sin_nombre'),
            'numero' => (int) $ultima->recurso_id,
            'cantidad' => max(1, $enviados),
        ];
        $clave = $deRevision ? 'revision' : $tipo->value;

        return new AvisoAlAdministrador(
            asunto: __("correo_administrador.{$clave}.asunto", $datos),
            quien: trans_choice("correo_administrador.{$clave}.que", $datos['cantidad'], $datos),
            app: match ($cuenta?->tipoCuenta) {
                TipoCuenta::Cliente => __('correo_administrador.app.cliente'),
                TipoCuenta::Proveedor => __('correo_administrador.app.operador'),
                default => null,
            },
            cuando: Carbon::parse($ultima->created_at)->timezone('America/La_Paz')->format('d/m/Y H:i'),
            accion: __("correo_administrador.{$clave}.accion"),
            enlace: $this->enlace($tipo, RecursoNotificable::from($ultima->recurso_tipo), (int) $ultima->recurso_id),
        );
    }

    private function enlace(TipoNotificacion $tipo, RecursoNotificable $recurso, int $id): string
    {
        if ($tipo === TipoNotificacion::ReporteDelChatAbierto) {
            return route('panel.reportes-chat.index');
        }

        return match ($recurso) {
            RecursoNotificable::Proveedor => route('panel.cuentas.proveedores.show', $id),
            RecursoNotificable::Operador => route('panel.cuentas.operadores.show', $id),
            RecursoNotificable::Dron => route('panel.cuentas.drones.show', $id),
            RecursoNotificable::Cliente => route('panel.cuentas.clientes.show', $id),
            RecursoNotificable::Solicitud => route('panel.solicitudes.show', $id),
            RecursoNotificable::Reclamo => route('panel.reclamos.show', $id),
            RecursoNotificable::Ticket => route('panel.soporte.show', $id),
            RecursoNotificable::SolicitudCambioDatos => route('panel.verificacion.cambios-de-datos.show', $id),
            RecursoNotificable::Documento, RecursoNotificable::Trabajo => route('panel.verificacion.documentos.index'),
        };
    }
}
