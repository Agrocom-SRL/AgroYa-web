<?php

namespace App\Dominios\Seguridad\Infraestructura\Codigos;

use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CorreoDelCodigo;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo de desarrollo con el código del celular (solo APP_ENV `local`, ver {@see EnviadorDeCodigoPorCorreoLocal}). Se
 * envía en línea, nunca a la cola: el código no se persiste. Usa la misma plantilla que el correo real
 * ({@see CorreoDelCodigo}), con el teléfono en el asunto (todos los códigos llegan a una sola casilla de Mailpit) y una
 * línea que avisa que reemplaza al canal real.
 */
final class CorreoDeCodigoLocal extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $telefono,
        public readonly string $codigo,
        public readonly string $canal,
        public readonly PropositoDeCodigo $proposito = PropositoDeCodigo::VerificarTelefono,
        public readonly int $vigenciaMinutos = 10,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('seguridad.codigos.correo_asunto_local', ['codigo' => $this->codigo, 'telefono' => $this->telefono]));
    }

    public function content(): Content
    {
        $aviso = __('seguridad.codigos.correo_local', ['canal' => mb_strtoupper($this->canal), 'telefono' => $this->telefono]);

        return new Content(
            view: CorreoDelCodigo::VISTA_HTML,
            text: CorreoDelCodigo::VISTA_TEXTO,
            with: CorreoDelCodigo::datos($this->codigo, '', $this->proposito, $this->vigenciaMinutos, $aviso),
        );
    }
}
