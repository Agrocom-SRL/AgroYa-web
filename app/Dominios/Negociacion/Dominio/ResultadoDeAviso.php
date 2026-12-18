<?php

namespace App\Dominios\Negociacion\Dominio;

/**
 * Cómo respondió un operador al aviso de una nueva solicitud (ADR 0099, B). Se guarda en `neg_solicitud_avisos.resultado`:
 * agregar un caso obliga a ampliar su CHECK en la misma migración.
 */
enum ResultadoDeAviso: string
{
    /** Avisado y sin respuesta todavía. */
    case Pendiente = 'pendiente';

    /** Ofertó o contraofertó en la solicitud. */
    case Oferto = 'oferto';

    /** Tocó «Omitir». */
    case Omitio = 'omitio';

    /** Pasó el plazo sin ofertar ni omitir (lo marca la tarea de oleadas, no este endpoint). */
    case EnVisto = 'en_visto';
}
