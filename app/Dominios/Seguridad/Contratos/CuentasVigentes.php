<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Vetar y eliminar toman la fila de la cuenta antes que nada. Lo que no puede colarse mientras tanto la toma también, como
 * primera sentencia de su transacción y antes de cualquier otro bloqueo: en orden de id, para no cruzarse.
 */
interface CuentasVigentes
{
    /**
     * @param  list<int>  $usuarioIds  todas deben seguir habilitadas.
     *
     * @throws CuentaNoVigente
     */
    public function bloquear(array $usuarioIds): void;
}
