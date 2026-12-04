<?php

namespace App\Dominios\Calificaciones\Dominio;

/**
 * A quién se califica (especificación §4.7): el cliente califica al proveedor y al
 * operador; el proveedor califica al cliente, que ve esa reseña (ADR 0051).
 */
enum SujetoCalificacion: string
{
    case Proveedor = 'proveedor';
    case Operador = 'operador';
    case Cliente = 'cliente';

    /** Los que reciben una calificación del cliente y cuentan para la reputación del proveedor. */
    public function esDelLadoProveedor(): bool
    {
        return $this !== self::Cliente;
    }

    /** @return list<self> */
    public static function delLadoProveedor(): array
    {
        return [self::Proveedor, self::Operador];
    }
}
