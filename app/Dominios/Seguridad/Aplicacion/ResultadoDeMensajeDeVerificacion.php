<?php

namespace App\Dominios\Seguridad\Aplicacion;

/** Qué pasó con un mensaje entrante de WhatsApp (ADR 0071). Cada caso dice si hay que responderle a la persona. */
enum ResultadoDeMensajeDeVerificacion: string
{
    case Verificada = 'verificada';
    case OtroNumero = 'otro_numero';
    case Vencida = 'vencida';
    /** Un mensaje sin código, repetido o de un remitente que superó el límite: no se hace ni se responde nada. */
    case Ignorado = 'ignorado';

    /** La clave de `seguridad.verificacion_whatsapp.respuestas` con el texto de respuesta, o `null` si no se responde. */
    public function claveDeRespuesta(): ?string
    {
        return match ($this) {
            self::Verificada => 'verificada',
            self::OtroNumero => 'otro_numero',
            self::Vencida => 'vencida',
            self::Ignorado => null,
        };
    }
}
