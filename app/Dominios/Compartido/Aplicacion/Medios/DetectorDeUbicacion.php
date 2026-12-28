<?php

namespace App\Dominios\Compartido\Aplicacion\Medios;

/**
 * Dice si una foto lleva coordenadas en sus metadatos. Busca el bloque EXIF dentro del archivo y lee su directorio GPS,
 * y busca la latitud en el XMP: sirve para JPG, PNG, WebP, HEIC, HEIF y AVIF sin depender de extensiones de PHP.
 *
 * Límite: no ve un EXIF o un XMP guardado comprimido dentro de un PNG, algo que no hacen las cámaras de los teléfonos.
 */
final class DetectorDeUbicacion
{
    private const int PUNTERO_GPS = 0x8825;

    private const int LATITUD = 0x0002;

    /** Más entradas que estas no es un directorio EXIF, sino bytes de la imagen que se le parecen. */
    private const int MAXIMO_DE_ENTRADAS = 512;

    public static function lleva(string $contenido): bool
    {
        return str_contains($contenido, 'GPSLatitude')
            || self::enExif($contenido, "II*\0", 'v', 'V')
            || self::enExif($contenido, "MM\0*", 'n', 'N');
    }

    private static function enExif(string $contenido, string $cabecera, string $corto, string $largo): bool
    {
        $inicio = -1;

        while (($inicio = strpos($contenido, $cabecera, $inicio + 1)) !== false) {
            $principal = self::numero($contenido, $inicio + 4, $largo, 4);
            $gps = $principal === null ? null : self::valor($contenido, $inicio + $principal, self::PUNTERO_GPS, $corto, $largo);

            if ($gps !== null && self::valor($contenido, $inicio + $gps, self::LATITUD, $corto, $largo) !== null) {
                return true;
            }
        }

        return false;
    }

    /** El valor de una etiqueta del directorio que empieza en `$directorio`, o `null` si no está. */
    private static function valor(string $contenido, int $directorio, int $etiqueta, string $corto, string $largo): ?int
    {
        $entradas = self::numero($contenido, $directorio, $corto, 2);

        if ($entradas === null || $entradas > self::MAXIMO_DE_ENTRADAS) {
            return null;
        }

        for ($i = 0; $i < $entradas; $i++) {
            $entrada = $directorio + 2 + 12 * $i;

            if (self::numero($contenido, $entrada, $corto, 2) === $etiqueta) {
                return self::numero($contenido, $entrada + 8, $largo, 4);
            }
        }

        return null;
    }

    private static function numero(string $contenido, int $posicion, string $formato, int $bytes): ?int
    {
        if ($posicion < 0 || $posicion + $bytes > strlen($contenido)) {
            return null;
        }

        return ((array) unpack($formato, $contenido, $posicion))[1] ?? null;
    }
}
