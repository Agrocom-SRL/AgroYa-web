<?php

namespace App\Dominios\Negociacion\Dominio;

/**
 * Estado de un reporte del chat (ADR 0047). Solo `MaquinaEstadosReporte` lo cambia, consultando {@see TransicionesReporte}.
 */
enum EstadoDeReporte: string
{
    case Abierto = 'abierto';
    case Resuelto = 'resuelto';
}
