<?php

namespace App\Dominios\Seguridad\Contratos;

/** ¿La cuenta es de las que usan las tiendas para revisar las apps (ADR 0097)? Esas no generan correos (ADR 0110). */
interface CuentasDeRevisionDeTiendas
{
    public function incluye(int $usuarioId): bool;
}
