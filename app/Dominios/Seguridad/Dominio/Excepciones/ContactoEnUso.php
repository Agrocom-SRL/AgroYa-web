<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * El correo o el celular que la cuenta quiere verificar ya es de otra cuenta del mismo tipo (ADR 0087, paso 4). La respuesta
 * no dice nada de esa otra cuenta.
 */
final class ContactoEnUso extends RuntimeException
{
    /** @param  'correo'|'telefono'  $contacto */
    public function __construct(public readonly string $contacto)
    {
        parent::__construct(Texto::de('seguridad.contacto.'.$contacto.'_en_uso'));
    }

    /** @return array{message: string, codigo: string} */
    public function cuerpo(): array
    {
        return ['message' => $this->getMessage(), 'codigo' => $this->contacto.'_en_uso'];
    }
}
