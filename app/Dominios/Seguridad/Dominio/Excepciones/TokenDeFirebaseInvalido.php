<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * El ID token de Firebase no sirve: firma, emisor, audiencia, vencimiento, antigüedad del ingreso, proveedor o teléfono.
 * La API responde siempre el mismo `422 firebase_token_invalido`; el motivo queda solo en la excepción interna (sin el
 * token), para no orientar a quien prueba tokens.
 */
final class TokenDeFirebaseInvalido extends RuntimeException
{
    public function __construct(public readonly string $motivo = 'invalido')
    {
        parent::__construct(Texto::de('seguridad.codigos.firebase_token_invalido'));
    }

    /** @return array{message: string, codigo: string} */
    public function cuerpo(): array
    {
        return ['message' => $this->getMessage(), 'codigo' => 'firebase_token_invalido'];
    }
}
