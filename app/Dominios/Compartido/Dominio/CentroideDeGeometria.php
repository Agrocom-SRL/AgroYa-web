<?php

namespace App\Dominios\Compartido\Dominio;

/**
 * Centroide aproximado de un GeoJSON: el promedio de los vértices del anillo
 * exterior de un `Polygon` (o del primer polígono de un `MultiPolygon`), de un
 * `Feature` o del primer `Feature` de una `FeatureCollection`; de un `Point`,
 * el propio punto. Es la única definición de «centro de un terreno»: la leen
 * el mercado y la columna `latitud`/`longitud` de `sol_terrenos`.
 *
 * Función pura, sin base de datos: una geometría nula o que no se entiende da `null`.
 */
final class CentroideDeGeometria
{
    /**
     * @param  array<string, mixed>|null  $geometria
     * @return array{latitud: float, longitud: float}|null
     */
    public static function de(?array $geometria): ?array
    {
        $latitudes = [];
        $longitudes = [];
        foreach (self::anillo($geometria) as $punto) {
            if (is_array($punto) && count($punto) >= 2) {
                $longitudes[] = (float) $punto[0];
                $latitudes[] = (float) $punto[1];
            }
        }

        if ($latitudes === []) {
            return null;
        }

        return ['latitud' => array_sum($latitudes) / count($latitudes), 'longitud' => array_sum($longitudes) / count($longitudes)];
    }

    /**
     * @param  array<string, mixed>|null  $geometria
     * @return list<mixed>
     */
    private static function anillo(?array $geometria): array
    {
        if ($geometria === null) {
            return [];
        }

        return match ($geometria['type'] ?? null) {
            'Feature' => self::anillo(is_array($geometria['geometry'] ?? null) ? $geometria['geometry'] : null),
            'FeatureCollection' => self::anillo(is_array($geometria['features'][0] ?? null) ? $geometria['features'][0] : null),
            'Polygon' => is_array($geometria['coordinates'][0] ?? null) ? $geometria['coordinates'][0] : [],
            'MultiPolygon' => is_array($geometria['coordinates'][0][0] ?? null) ? $geometria['coordinates'][0][0] : [],
            // Un punto es un anillo de un solo vértice: su centro es él mismo.
            'Point' => is_array($geometria['coordinates'] ?? null) ? [$geometria['coordinates']] : [],
            default => [],
        };
    }
}
