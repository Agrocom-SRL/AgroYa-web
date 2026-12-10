<?php

namespace App\Dominios\Seguridad\Contratos;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * El registro no trae una verificación de teléfono que sirva (ADR 0071): falta y es obligatoria, o el token no existe,
 * venció, ya se usó o es de otro teléfono. La API responde `422` con un código para que la app vuelva a verificar.
 */
final class TokenDeVerificacionInvalido extends RuntimeException
{
    public const REQUERIDO = 'verificacion_de_telefono_requerida';

    public const INVALIDO = 'token_de_verificacion_invalido';

    public function __construct(public readonly string $codigo = self::INVALIDO)
    {
        parent::__construct(Texto::de('seguridad.verificacion_whatsapp.'.($codigo === self::REQUERIDO ? 'requerida' : 'token_invalido')));
    }

    /** @return array{message: string, codigo: string} */
    public function cuerpo(): array
    {
        return ['message' => $this->getMessage(), 'codigo' => $this->codigo];
    }
}
