<?php

namespace App\Dominios\Soporte\Dominio;

/**
 * Estado de un ticket de soporte (ADR 0057). Solo `MaquinaEstadosTicket` lo cambia,
 * consultando {@see TransicionesTicket}.
 *
 * - `abierto`: la persona lo envió y soporte aún no lo atiende.
 * - `en_atencion`: soporte lo tomó o la persona respondió a una respuesta de soporte.
 * - `respondido`: soporte respondió y espera a la persona.
 * - `cerrado`: resuelto; la persona o soporte lo cierran, o se cierra solo si la persona no contesta.
 */
enum EstadoTicket: string
{
    case Abierto = 'abierto';
    case EnAtencion = 'en_atencion';
    case Respondido = 'respondido';
    case Cerrado = 'cerrado';

    /** El ticket admite mensajes de las dos partes. */
    public function estaVivo(): bool
    {
        return $this !== self::Cerrado;
    }

    /** Soporte tiene algo que hacer con él. */
    public function esperaASoporte(): bool
    {
        return $this === self::Abierto || $this === self::EnAtencion;
    }

    public function tono(): string
    {
        return match ($this) {
            self::Abierto => 'warning',
            self::EnAtencion => 'info',
            self::Respondido => 'success',
            self::Cerrado => 'neutral',
        };
    }
}
