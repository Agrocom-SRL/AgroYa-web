<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Si el producto que se aplica es líquido o sólido (HU-79). Mismo vocabulario
 * que `TipoInsumo` de Operaciones, pero propio de este módulo: un módulo no usa
 * el dominio de otro (ADR 0003).
 */
enum TipoInsumoSolicitud: string
{
    case Liquido = 'liquido';
    case Solido = 'solido';
}
