<?php

namespace App\Dominios\Seguridad\Contratos;

/** Datos de la empresa que puede mostrar una página pública (Panel › Organización). */
interface DatosPublicosEmpresa
{
    /** @return array<string, mixed> */
    public function todos(): array;
}
