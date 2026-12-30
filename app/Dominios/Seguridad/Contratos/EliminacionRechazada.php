<?php

namespace App\Dominios\Seguridad\Contratos;

use RuntimeException;

/** La cuenta no se puede eliminar desde el panel; `motivos` son las claves de los impedimentos. */
final class EliminacionRechazada extends RuntimeException
{
    /** @param  list<string>  $motivos */
    public function __construct(public readonly array $motivos)
    {
        parent::__construct(implode(', ', $motivos));
    }
}
