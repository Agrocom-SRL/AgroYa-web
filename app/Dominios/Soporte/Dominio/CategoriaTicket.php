<?php

namespace App\Dominios\Soporte\Dominio;

/** Lo que la persona quiere decirle a soporte (ADR 0057). Un `reclamo` de soporte no es el reclamo de un servicio entre partes (ADR 0033). */
enum CategoriaTicket: string
{
    case Reclamo = 'reclamo';
    case Queja = 'queja';
    case Sugerencia = 'sugerencia';
    case Consulta = 'consulta';
    case ProblemaTecnico = 'problema_tecnico';
}
