<?php

namespace App\Dominios\Negociacion\Dominio;

/** Qué se reporta: un mensaje (de texto o una foto del chat) o la conversación entera de una solicitud. */
enum ObjetoDeReporte: string
{
    case Mensaje = 'mensaje';
    case Conversacion = 'conversacion';
}
