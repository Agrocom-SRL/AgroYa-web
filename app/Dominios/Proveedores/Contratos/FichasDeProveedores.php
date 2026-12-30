<?php

namespace App\Dominios\Proveedores\Contratos;

/** La ficha de varios proveedores de una sola vez, para los listados de otros módulos (sin consultar fila por fila). */
interface FichasDeProveedores
{
    /**
     * Incluye los dados de baja: su historia sigue contando.
     *
     * @param  list<int>  $ids
     * @return array<int, DatosProveedor> por id
     */
    public function porIds(array $ids): array;
}
