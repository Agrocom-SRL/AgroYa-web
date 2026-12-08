<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Tabla de transiciones permitidas de las propuestas entre las dos partes de un trabajo adjudicado: reprogramar el inicio y
 * terminar de común acuerdo (ADR 0058; invariante 7 de CLAUDE.md). Las dos nacen `pendiente` y se resuelven una sola vez:
 * la otra parte la deja `aceptada` o `rechazada`, o el plazo de 48 h la deja `vencida` (o el inicio del trabajo, que la hace
 * innecesaria). Los tres destinos son finales. Pura, sin Eloquent ni base.
 */
final class TransicionesPropuesta
{
    public const string PENDIENTE = 'pendiente';

    public const string ACEPTADA = 'aceptada';

    public const string RECHAZADA = 'rechazada';

    public const string VENCIDA = 'vencida';

    /** @var array<string, list<string>> */
    private const array PERMITIDAS = [
        self::PENDIENTE => [self::ACEPTADA, self::RECHAZADA, self::VENCIDA],
        self::ACEPTADA => [],
        self::RECHAZADA => [],
        self::VENCIDA => [],
    ];

    public static function permitida(string $desde, string $hacia): bool
    {
        return in_array($hacia, self::PERMITIDAS[$desde] ?? [], true);
    }
}
