<?php

namespace App\Dominios\Solicitudes\Dominio;

use Brick\Math\BigDecimal;

/**
 * La política de calificación aplicada al cliente (política de calificación,
 * «Promedio y umbrales»): bajo el umbral, con el mínimo de calificaciones, el
 * cliente recibe un aviso. No se le limita nada: ninguna sanción se aplica sola
 * (ADR 0113). Un promedio que se recupera retira el aviso. Pura: decide, no escribe.
 */
final class PoliticaDeCliente
{
    public const NADA = 'nada';

    public const AVISAR = 'avisar';

    public const RESTABLECER = 'restablecer';

    /**
     * @param  bool  $avisado  si hay un aviso vigente.
     * @return self::NADA|self::AVISAR|self::RESTABLECER
     */
    public static function evaluar(string $promedio, int $conteo, bool $avisado, string $umbral, int $minimoConteo): string
    {
        $bajo = $conteo >= $minimoConteo && BigDecimal::of($promedio)->isLessThan(BigDecimal::of($umbral));

        if (! $bajo) {
            return $avisado ? self::RESTABLECER : self::NADA;
        }

        return $avisado ? self::NADA : self::AVISAR;
    }
}
