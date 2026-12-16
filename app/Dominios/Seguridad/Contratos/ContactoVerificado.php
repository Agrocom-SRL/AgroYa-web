<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * El contacto que probó la persona con el código (ADR 0087): el celular en E.164 o el correo en minúsculas, uno solo.
 * Lo devuelve el canje del token de verificación; el registro lo guarda como contacto verificado de la cuenta.
 */
final readonly class ContactoVerificado
{
    public function __construct(
        public ?string $telefono,
        public ?string $correo,
    ) {}

    public function esCorreo(): bool
    {
        return $this->correo !== null;
    }
}
