<?php

namespace App\Dominios\Seguridad\Contratos;

/** Lo que frena la eliminación que decide la oficina, no la que pide la propia persona. */
interface ImpideEliminacionPorOficina
{
    /** @return list<string> */
    public function impedimentosDeOficina(int $usuarioId): array;
}
