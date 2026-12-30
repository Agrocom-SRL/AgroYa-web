<?php

namespace App\Dominios\Negociacion\Dominio;

/** Por qué terminó una reserva de una solicitud preferente (ADR 0120). Solo se guarda; no sale en ninguna respuesta. */
enum MotivoDeLiberacion: string
{
    case Vencida = 'vencida';
    case Omitida = 'omitida';
    case SinEquipo = 'sin_equipo';
    case Urgente = 'urgente';
}
