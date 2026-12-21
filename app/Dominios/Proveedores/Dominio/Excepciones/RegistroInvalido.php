<?php

namespace App\Dominios\Proveedores\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * Una operación que el solicitante no puede hacer sobre un registro ajeno o fuera de estado. Desde la F-A del ADR
 * 0100 ya no lleva las fábricas de documentos: esas viven en `Verificacion\Dominio\Excepciones\RegistroInvalido`
 * (`sujetoAjeno` queda en los dos: lo usan tanto el alta de operadores de este módulo como los documentos).
 */
final class RegistroInvalido extends RuntimeException
{
    /** `esAjeno`: el registro existe pero no es de quien pregunta; la API responde 404, nunca 403 (invariante 5). */
    private function __construct(string $mensaje, public readonly bool $esAjeno = false)
    {
        parent::__construct($mensaje);
    }

    public static function sinProveedor(): self
    {
        return new self(Texto::de('proveedores.errores.sin_proveedor'));
    }

    public static function proveedorNoAprobado(): self
    {
        return new self(Texto::de('proveedores.errores.proveedor_no_aprobado'));
    }

    public static function proveedorSinOperadores(): self
    {
        return new self(Texto::de('proveedores.errores.titular_no_es_operador'));
    }

    public static function sujetoAjeno(): self
    {
        return new self(Texto::de('proveedores.errores.sujeto_ajeno'), true);
    }

    public static function tipoDeProveedorSinPersonal(): self
    {
        return new self(Texto::de('proveedores.errores.independiente_sin_operadores'));
    }
}
