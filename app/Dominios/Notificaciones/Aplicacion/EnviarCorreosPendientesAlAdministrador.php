<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Compartido\Aplicacion\ConfiguracionDeCorreo;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Correo\AvisoAlAdministrador;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\CorreoPendiente;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Soporte\Contratos\LecturaTicketsDeLaWeb;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * Envía UN correo con lo pendiente de un grupo (ADR 0110) y lo marca. Si el envío falla, lanza y las filas quedan pendientes
 * para el reintento. El destino lo dice {@see DestinatariosDeAvisos}.
 */
final class EnviarCorreosPendientesAlAdministrador
{
    public function __construct(
        private readonly DestinatariosDeAvisos $destinos,
        private readonly LecturaCuentas $cuentas,
        private readonly ConfiguracionDeCorreo $correo,
        private readonly CorreoAlAdministrador $avisos,
        private readonly LecturaTicketsDeLaWeb $ticketsWeb,
    ) {}

    public function ejecutar(string $grupo): void
    {
        $filas = $this->pendientes()->where('grupo', $grupo)->orderBy('id')->get();

        if ($filas->isEmpty()) {
            return;
        }

        // Con los avisos apagados se descartan; sin nadie a quien escribir quedan pendientes para cuando haya un correo.
        if ($this->avisos->activado()) {
            $destinos = $this->destinos->lista();

            if ($destinos === []) {
                return;
            }

            $this->correo->aplicar();
            Mail::purge();

            Notification::route('mail', $destinos)->notifyNow($this->armar($filas->all()));
        }

        $filas->each(static fn (CorreoPendiente $fila) => $fila->update(['enviado_en' => now()]));
    }

    /**
     * El nombre de un ticket web lo escribe cualquiera y va al principio de una línea que se lee como Markdown: solo letras,
     * números y puntuación simple; sin marcas de lista al inicio y sin nada que el lector de correo convierta en enlace.
     */
    private static function nombreInofensivo(string $nombre): string
    {
        $limpio = preg_replace('/[^\p{L}\p{M}\p{N}\s\'’.,-]+/u', ' ', $nombre) ?? '';
        $limpio = preg_replace(['/\.(?=\S)/u', '/\s+/u', '/^[^\p{L}]+/u'], ['. ', ' ', ''], $limpio) ?? '';

        return trim($limpio);
    }

    /**
     * Grupos con algo sin enviar de las últimas 24 horas anotado hace al menos `$minutos` (lo que un envío no logró o no tuvo
     * a quién mandar).
     *
     * @return list<string>
     */
    public function gruposPendientes(int $minutos): array
    {
        return $this->pendientes()->where('created_at', '<=', now()->subMinutes($minutos))->distinct()->pluck('grupo')->all();
    }

    /**
     * Lo más viejo que 24 horas ya no se envía: al configurar un correo no llega una avalancha de atrasados.
     *
     * @return Builder<CorreoPendiente>
     */
    private function pendientes(): Builder
    {
        return CorreoPendiente::query()->whereNull('enviado_en')->where('created_at', '>=', now()->subDay());
    }

    /** @param  array<int, CorreoPendiente>  $filas */
    private function armar(array $filas): AvisoAlAdministrador
    {
        $ultima = $filas[array_key_last($filas)];
        $tipo = TipoNotificacion::from($ultima->tipo);
        $actor = $ultima->actor_usuario_id;
        $cuenta = $actor === null ? null : ($this->cuentas->porIds([$actor])[$actor] ?? null);
        $nombre = $cuenta->nombre ?? __('correo_administrador.sin_nombre');

        if (str_starts_with($ultima->grupo, 'revision:')) {
            [$asunto, $quien, $accion, $enlace] = $this->loEnviadoARevision($filas, $nombre);
        } else {
            $datos = ['nombre' => $nombre, 'numero' => $ultima->recurso_id];
            $asunto = __("correo_administrador.{$tipo->value}.asunto", $datos);
            $quien = __("correo_administrador.{$tipo->value}.que", $datos);
            $accion = __("correo_administrador.{$tipo->value}.accion");
            $enlace = $this->enlace($tipo, RecursoNotificable::from($ultima->recurso_tipo), $ultima->recurso_id);

            // Un ticket del formulario público no tiene cuenta detrás, aunque quien lo envió tuviera una sesión abierta.
            if ($tipo === TipoNotificacion::TicketCreado && ($web = $this->ticketsWeb->nombre($ultima->recurso_id)) !== null) {
                $web = self::nombreInofensivo($web);
                $quien = $web === ''
                    ? __('correo_administrador.ticket_creado.que_web_sin_nombre')
                    : __('correo_administrador.ticket_creado.que_web', ['nombre' => $web]);
                $cuenta = null;
            }
        }

        return new AvisoAlAdministrador(
            asunto: $asunto,
            quien: $quien,
            app: match ($cuenta?->tipoCuenta) {
                TipoCuenta::Cliente => __('correo_administrador.app.cliente'),
                TipoCuenta::Proveedor => __('correo_administrador.app.operador'),
                default => null,
            },
            cuando: Carbon::parse($ultima->created_at)->timezone('America/La_Paz')->format('d/m/Y H:i'),
            accion: $accion,
            enlace: $enlace,
        );
    }

    /**
     * Un grupo de revisión: cuenta documentos y drones por separado. Con los dos, el botón va a la ficha de la cuenta; con uno
     * solo, a la pantalla de ese envío.
     *
     * @param  array<int, CorreoPendiente>  $filas
     * @return array{0: string, 1: string, 2: string, 3: string} asunto, qué se envió, qué hacer y enlace
     */
    private function loEnviadoARevision(array $filas, string $nombre): array
    {
        $todas = collect($filas);
        $esDeDron = static fn (CorreoPendiente $f): bool => $f->recurso_tipo === RecursoNotificable::Dron->value;
        $esDocumento = static fn (CorreoPendiente $f): bool => $f->tipo === TipoNotificacion::DocumentosPorRevisar->value;

        $documentos = $todas->filter($esDocumento);
        $drones = $todas->filter($esDeDron);
        $cuantosDrones = $drones->unique('recurso_id')->count();

        $partes = [];

        if ($documentos->isNotEmpty()) {
            $partes[] = trans_choice('correo_administrador.revision.documentos', $documentos->count());
        }

        if ($cuantosDrones > 0) {
            $partes[] = trans_choice('correo_administrador.revision.drones', $cuantosDrones);
        }

        $clave = match (true) {
            $documentos->isNotEmpty() && $cuantosDrones === 0 => 'documentos',
            $documentos->isEmpty() && $cuantosDrones > 0 => 'dron',
            default => 'varios',
        };

        // La fila que lleva a la cuenta: un documento o el reenvío de la cuenta, nunca un dron.
        $deLaCuenta = $documentos->last() ?? $todas->reject($esDeDron)->last();
        $destino = $deLaCuenta ?? $drones->last() ?? $todas->last();

        return [
            __("correo_administrador.revision.asunto.{$clave}", ['nombre' => $nombre]),
            $partes === []
                ? __('correo_administrador.revision.reenvio', ['nombre' => $nombre])
                : __('correo_administrador.revision.envio', ['nombre' => $nombre, 'lista' => implode(__('correo_administrador.revision.y'), $partes)]),
            __('correo_administrador.revision.accion'),
            $this->enlace(TipoNotificacion::from($destino->tipo), RecursoNotificable::from($destino->recurso_tipo), $destino->recurso_id),
        ];
    }

    private function enlace(TipoNotificacion $tipo, RecursoNotificable $recurso, int $id): string
    {
        if ($tipo === TipoNotificacion::ReporteDelChatAbierto) {
            return route('panel.reportes-chat.index');
        }

        if ($tipo === TipoNotificacion::EliminacionFallida) {
            return url('/');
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
