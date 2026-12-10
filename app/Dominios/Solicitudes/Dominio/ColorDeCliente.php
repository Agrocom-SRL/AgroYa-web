<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Color propio de cada cliente en el mapa del panel (ADR 0080): determinístico, derivado de su id, para reconocer de
 * un vistazo qué propiedades y solicitudes son de quién. La paleta vive SOLO acá y excluye los verdes (salvo limas
 * fluorescentes), el naranja del acento y el vino del peligro, que el mapa reserva para el estado de la solicitud.
 *
 * Son datos (un color por cliente, no un tema), por eso son hexadecimales y no tokens CSS; el JS los aplica como
 * variable `--ag-mapa-cliente` de cada marcador.
 */
final class ColorDeCliente
{
    /** @var list<string> */
    public const PALETA = [
        '#00B8D4', // cian
        '#29B6F6', // celeste
        '#2979FF', // azul eléctrico
        '#1E88E5', // azul
        '#3949AB', // índigo
        '#536DFE', // índigo claro
        '#5E35B1', // morado profundo
        '#7C4DFF', // violeta
        '#B388FF', // lavanda
        '#8E24AA', // púrpura
        '#D500F9', // fucsia violáceo
        '#CE93D8', // lila
        '#18FFFF', // aguamarina fluorescente
        '#AEEA00', // lima
        '#C6FF00', // lima fluorescente
        '#546E7A', // pizarra
    ];

    /** El paso es coprimo con el tamaño de la paleta: ids consecutivos no reciben tonos vecinos. */
    private const PASO = 7;

    public static function de(int $clienteId): string
    {
        return self::PALETA[(abs($clienteId) * self::PASO) % count(self::PALETA)];
    }
}
