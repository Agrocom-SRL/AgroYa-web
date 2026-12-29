<?php

namespace App\Dominios\Notificaciones\Infraestructura\Correo;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** El correo al buzón administrativo (ADR 0110): sin adjuntos ni datos sensibles, con un botón a la pantalla del panel. */
final class AvisoAlAdministrador extends Notification
{
    public function __construct(
        public readonly string $asunto,
        public readonly string $quien,
        public readonly ?string $app,
        public readonly string $cuando,
        public readonly string $accion,
        public readonly string $enlace,
    ) {}

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $correo = (new MailMessage)->subject($this->asunto)->greeting($this->asunto)->line($this->quien);

        if ($this->app !== null) {
            $correo->line(__('correo_administrador.linea_app', ['app' => $this->app]));
        }

        return $correo
            ->line(__('correo_administrador.linea_cuando', ['cuando' => $this->cuando]))
            ->line($this->accion)
            ->action(__('correo_administrador.boton'), $this->enlace)
            ->salutation(__('configuracion.correo_prueba.despedida'));
    }
}
