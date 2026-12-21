<?php

namespace App\Dominios\Legal\Dominio\Excepciones;

use RuntimeException;

/**
 * Se intentó editar o volver a publicar una versión de un documento legal que ya está publicada. Una versión
 * publicada es inmutable (ADR 0099 punto 7, invariante 2 de `CLAUDE.md` en espíritu): una corrección es una
 * versión nueva, nunca un `UPDATE` sobre la publicada.
 */
final class VersionYaPublicada extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Esta versión ya está publicada: no se puede editar ni publicar de nuevo. Crea una versión nueva.');
    }
}
