<?php

namespace App\Dominios\Compartido\Dominio;

/**
 * Limpia un valor de `/panel/configuracion` tal como llega al copiarlo de otra web (por ejemplo, un
 * identificador): quita en todo el texto los caracteres de formato Unicode (`\p{Cf}`: marcas y aislamientos de dirección
 * U+200E/U+200F, U+202A–U+202E, U+2066–U+2069, espacios de ancho cero U+200B–U+200D, U+2060 y el BOM U+FEFF) y en
 * los extremos los espacios, incluidos los no separables. `trim()` no los quita, y un U+2069 al final del
 * identificador hace que el proveedor responda que el objeto no existe.
 *
 * Es la única fuente de esta limpieza: la usan el guardado y la validación del formulario.
 */
final class ValorDeConfiguracion
{
    public static function limpiar(string $valor): string
    {
        $sinFormato = preg_replace('/\p{Cf}+/u', '', $valor) ?? $valor;

        return preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $sinFormato) ?? trim($sinFormato);
    }
}
