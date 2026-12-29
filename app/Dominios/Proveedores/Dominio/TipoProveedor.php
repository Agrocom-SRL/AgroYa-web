<?php

namespace App\Dominios\Proveedores\Dominio;

/**
 * Tipo de proveedor (ADR 0028): `propio` es Agrocom, único y con prioridad de
 * asignación (ADR 0030); `independiente` es un operador que es su propio
 * proveedor; `tercero` es un registro heredado con varios operadores: no se crean
 * nuevos (ADR 0115).
 */
enum TipoProveedor: string
{
    case Propio = 'propio';
    case Independiente = 'independiente';
    case Tercero = 'tercero';

    /** Tipos que una persona puede pedir al registrarse por su cuenta. */
    public function seRegistraPorSiMismo(): bool
    {
        return $this !== self::Propio;
    }

    /** Quien se registra como independiente es también el operador de su proveedor. */
    public function titularEsOperador(): bool
    {
        return $this === self::Independiente;
    }

    /** @return list<self> los que admite un alta nueva: ya no nacen `tercero` (ADR 0115). */
    public static function registrables(): array
    {
        return [self::Independiente];
    }
}
