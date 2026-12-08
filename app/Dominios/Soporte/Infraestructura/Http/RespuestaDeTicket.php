<?php

namespace App\Dominios\Soporte\Infraestructura\Http;

use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use Illuminate\Http\JsonResponse;

/**
 * Traduce un rechazo de soporte a la respuesta de la API: un registro ajeno es 404 (invariante 5), un paso que el
 * estado del ticket no admite es 409, el tope de tickets abiertos es 429 y el resto es 422 con el campo.
 */
final class RespuestaDeTicket
{
    public static function de(TicketInvalido $excepcion): JsonResponse
    {
        if ($excepcion->esConflicto) {
            return response()->json(['message' => $excepcion->getMessage()], 409);
        }

        if ($excepcion->esLimite) {
            return response()->json(['message' => $excepcion->getMessage()], 429);
        }

        return RechazoDeDominio::respuesta($excepcion);
    }
}
