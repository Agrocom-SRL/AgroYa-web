<?php

namespace App\Dominios\Negociacion\Dominio;

/**
 * Tabla de transiciones permitidas del reporte del chat (invariante 7 de CLAUDE.md, ADR 0047): `abierto` pasa a
 * `resuelto` cuando soporte decide, y `resuelto` es final (volver a reportar crea un reporte nuevo). Pura: sin Eloquent.
 */
final class TransicionesReporte
{
    /** @var array<string, list<EstadoDeReporte>> */
    private const array PERMITIDAS = [
        'abierto' => [EstadoDeReporte::Resuelto],
        'resuelto' => [],
    ];

    public static function permitida(EstadoDeReporte $desde, EstadoDeReporte $hacia): bool
    {
        return in_array($hacia, self::PERMITIDAS[$desde->value], true);
    }
}
