<?php

namespace App\Dominios\Solicitudes\Dominio;

use Illuminate\Support\Str;

/**
 * El municipio es texto libre (lo escribe el cliente en la app), así que «Santa Cruz», «SANTA  CRUZ » y «Santa Cruz»
 * con tilde de más son el mismo para el filtro del mapa. La clave es el nombre sin mayúsculas, sin acentos y con los
 * espacios colapsados.
 */
final class NombreDeMunicipio
{
    public static function clave(?string $nombre): string
    {
        return Str::lower(Str::ascii(self::limpio($nombre)));
    }

    /** El nombre tal como se escribió, solo con los espacios recortados y colapsados. */
    public static function limpio(?string $nombre): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $nombre));
    }
}
