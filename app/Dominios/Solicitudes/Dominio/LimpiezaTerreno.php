<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Cuán limpio está el terreno para volar (catálogo de HU-73). Lo declara el
 * cliente en su propiedad y se copia a la solicitud; no es lo mismo que
 * `acceso_dificil`, que habla de cómo se llega al lote.
 */
enum LimpiezaTerreno: string
{
    case Limpio = 'limpio';
    case AlgunosObstaculos = 'algunos_obstaculos';
    case MuchosObstaculos = 'muchos_obstaculos';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $caso): string => $caso->value, self::cases());
    }
}
