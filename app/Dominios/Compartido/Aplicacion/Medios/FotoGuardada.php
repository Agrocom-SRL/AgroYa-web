<?php

namespace App\Dominios\Compartido\Aplicacion\Medios;

/** Una foto recién guardada: los datos son los del archivo del disco, no los del que subió la persona. */
final readonly class FotoGuardada
{
    public function __construct(
        public string $ruta,
        public string $hash,
        public int $bytes,
        public string $mime,
    ) {}
}
