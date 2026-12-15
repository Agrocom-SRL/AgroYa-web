<?php

namespace App\Dominios\Seguridad\Infraestructura\Codigos;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo de desarrollo con el código del celular (solo APP_ENV `local`, ver {@see EnviadorDeCodigoPorCorreoLocal}). Se
 * envía en línea, nunca a la cola: el código no se persiste.
 */
final class CorreoDeCodigoLocal extends Mailable
{
    use Queueable;

    public function __construct(public readonly string $telefono, public readonly string $codigo, public readonly string $canal) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Código AgroYa para '.$this->telefono);
    }

    public function content(): Content
    {
        $telefono = e($this->telefono);
        $codigo = e($this->codigo);
        $canal = e($this->canal);

        return new Content(htmlString: <<<HTML
            <p>Código de verificación para <strong>{$telefono}</strong>:</p>
            <p style="font-size:28px;font-weight:bold;letter-spacing:4px">{$codigo}</p>
            <p>Entorno local: este correo reemplaza el envío por {$canal}, que no está configurado.</p>
            HTML);
    }
}
