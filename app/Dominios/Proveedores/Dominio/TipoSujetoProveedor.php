<?php

namespace App\Dominios\Proveedores\Dominio;

/**
 * El proveedor titular o su operador, para la propia máquina de aprobación de este módulo (ADR 0032). Es la
 * versión acotada, dentro de `Proveedores`, de `Verificacion\Dominio\TipoSujeto` (que además tiene `dron` y
 * `cliente`, de otros módulos): un módulo no importa el `Dominio` de otro (ADR 0003, regla 2), así que la
 * aprobación de proveedor/operador no puede tipar contra el enum de `Verificacion` aunque comparta los mismos
 * dos valores de cadena. Nace con la F-A del ADR 0100, al mudarse los documentos y su `TipoSujeto` a `Verificacion`.
 */
enum TipoSujetoProveedor: string
{
    case Proveedor = 'proveedor';
    case Operador = 'operador';
}
