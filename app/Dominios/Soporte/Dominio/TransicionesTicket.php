<?php

namespace App\Dominios\Soporte\Dominio;

/**
 * Tabla de transiciones permitidas del ticket (invariante 7 de CLAUDE.md, ADR 0057):
 * `abierto` pasa a `en_atencion` cuando soporte lo toma, a `respondido` cuando soporte
 * responde y a `cerrado`; `en_atencion` a `respondido` y a `cerrado`; `respondido` vuelve a
 * `en_atencion` cuando la persona contesta y pasa a `cerrado`; `cerrado` vuelve a `abierto`
 * al reabrirlo. Pura, sin Eloquent ni base.
 */
final class TransicionesTicket
{
    /** @var array<string, list<EstadoTicket>> */
    private const array PERMITIDAS = [
        'abierto' => [EstadoTicket::EnAtencion, EstadoTicket::Respondido, EstadoTicket::Cerrado],
        'en_atencion' => [EstadoTicket::Respondido, EstadoTicket::Cerrado],
        'respondido' => [EstadoTicket::EnAtencion, EstadoTicket::Cerrado],
        'cerrado' => [EstadoTicket::Abierto],
    ];

    public static function permitida(EstadoTicket $desde, EstadoTicket $hacia): bool
    {
        return in_array($hacia, self::PERMITIDAS[$desde->value], true);
    }

    /** @return list<EstadoTicket> */
    public static function destinosDesde(EstadoTicket $desde): array
    {
        return self::PERMITIDAS[$desde->value];
    }
}
