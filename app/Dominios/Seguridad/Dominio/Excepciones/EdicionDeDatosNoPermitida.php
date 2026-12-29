<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use RuntimeException;

/** Un dato propio que la cuenta intentó cambiar no es editable ahora (p. ej. el nombre ya verificado con el documento). */
final class EdicionDeDatosNoPermitida extends RuntimeException
{
    /**
     * @param  string  $campo  El campo del contrato que se rechazó.
     * @param  string  $codigo  El `codigo` de la respuesta: `identidad_verificada`, `correo_en_uso`, `ultimo_contacto_verificado` (ADR 0087, paso 4) o `no_editable` (p. ej. `empresa` enviada por un operador de una empresa, ADR 0096).
     */
    public function __construct(public readonly string $campo, string $motivo, public readonly string $codigo = 'identidad_verificada')
    {
        parent::__construct($motivo);
    }
}
