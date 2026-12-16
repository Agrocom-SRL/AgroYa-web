<?php

namespace App\Dominios\Seguridad\Infraestructura\Notificaciones;

use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo con el código de un solo uso (ADR 0046, punto 27), en español y por `Notification` (nunca `Mail::raw`).
 * El código viaja en el asunto y el cuerpo del correo y en ningún otro lado: ni logs ni bitácora. Diseño en
 * {@see CorreoDelCodigo}.
 */
final class CodigoDeVerificacion extends Notification
{
    public function __construct(
        private readonly string $nombre,
        private readonly string $codigo,
        private readonly PropositoDeCodigo $proposito,
        private readonly int $vigenciaMinutos,
    ) {}

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(CorreoDelCodigo::asunto($this->codigo))
            ->view(
                ['html' => CorreoDelCodigo::VISTA_HTML, 'text' => CorreoDelCodigo::VISTA_TEXTO],
                CorreoDelCodigo::datos($this->codigo, $this->nombre, $this->proposito, $this->vigenciaMinutos),
            );
    }
}
