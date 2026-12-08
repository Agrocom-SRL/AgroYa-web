<?php

namespace App\Dominios\Solicitudes\Contratos;

/** Lectura de la ficha de cliente de la propia cuenta para «Mis datos». */
interface LecturaDeDatosPropiosDelCliente
{
    /** Los datos de la ficha de cliente de la cuenta; `null` si la cuenta no tiene ficha. */
    public function de(int $usuarioId): ?DatosPropiosDelCliente;
}
