<?php

namespace App\Dominios\Seguridad\Infraestructura\Whatsapp;

use App\Dominios\Seguridad\Aplicacion\RecibirMensajeDeVerificacion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Atiende un mensaje del webhook fuera de la petición (Meta espera un `200` rápido). Lleva solo el id del mensaje, el
 * remitente y el código ya extraído: el texto de la persona nunca entra a la cola. Si responderle falla, la verificación
 * ya quedó hecha y solo se deja un aviso sin datos de la persona.
 */
final class ProcesarMensajeDeVerificacion implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $mensajeId,
        public readonly string $remitente,
        public readonly ?string $codigo,
    ) {}

    public function handle(RecibirMensajeDeVerificacion $recibir, RespondedorDeWhatsapp $respondedor): void
    {
        $resultado = $recibir->ejecutar($this->mensajeId, $this->remitente, $this->codigo);
        $clave = $resultado->claveDeRespuesta();

        if ($clave === null) {
            return;
        }

        try {
            $respondedor->responder($this->remitente, __('seguridad.verificacion_whatsapp.respuestas.'.$clave));
        } catch (Throwable $falla) {
            Log::warning('No se pudo responder la verificación por WhatsApp.', ['resultado' => $resultado->value, 'falla' => $falla::class]);
        }
    }
}
