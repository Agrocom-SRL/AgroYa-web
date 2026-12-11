<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Color propio de cada cliente en el mapa del panel (ADR 0080): determinístico, derivado de su id, para reconocer de
 * un vistazo qué propiedades y solicitudes son de quién. Solo colorea los pines de propiedades. La paleta vive SOLO acá: colores sólidos y saturados
 * del círculo cromático, sin ningún verde (ni lima), y sin naranjas, ámbares ni rojos vivos, que el mapa reserva para el
 * naranja del acento (abierta), el vino del peligro (cancelada) y el verde del éxito (finalizada).
 *
 * Son datos (un color por cliente, no un tema), por eso son hexadecimales y no tokens CSS; el JS los aplica como
 * variable `--ag-mapa-cliente` de cada marcador.
 */
final class ColorDeCliente
{
    /** @var list<string> */
    public const PALETA = [
        '#00B8D4', // cian
        '#0288D1', // azul cielo
        '#2962FF', // azul real
        '#1565C0', // azul
        '#0D47A1', // azul marino
        '#283593', // índigo
        '#3F51B5', // índigo claro
        '#5E35B1', // morado profundo
        '#7C4DFF', // violeta
        '#8E24AA', // púrpura
        '#AA00FF', // violeta eléctrico
        '#D500A8', // magenta
        '#E91E8C', // rosa
        '#00838F', // turquesa oscuro
        '#6D4C41', // marrón
        '#546E7A', // pizarra
    ];

    /** El paso es coprimo con el tamaño de la paleta: ids consecutivos no reciben tonos vecinos. */
    private const PASO = 7;

    public static function de(int $clienteId): string
    {
        return self::PALETA[(abs($clienteId) * self::PASO) % count(self::PALETA)];
    }
}
