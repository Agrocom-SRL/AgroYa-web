<?php

namespace App\Dominios\Flota\Contratos;

use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;

/**
 * Qué ofertas y trabajos de un proveedor son de una cuenta. El titular responde por todos; un integrante, solo por aquellos
 * en los que es la persona que opera: la del equipo y, sin equipo, la misma que se muestra como quien atiende
 * ({@see NombreVisibleDelProveedor::operadorVisible()}).
 */
final class AlcanceDelIntegrante
{
    public function __construct(
        private readonly LecturaIntegrantesDeEquipo $equipos,
        private readonly NombreVisibleDelProveedor $nombreVisible,
    ) {}

    public function leCorresponde(DatosProveedor $proveedor, int $usuarioId, ?int $equipoId): bool
    {
        return $proveedor->usuarioTitularId === $usuarioId || $this->esQuienOpera($proveedor, $usuarioId, $equipoId);
    }

    public function esQuienOpera(DatosProveedor $proveedor, int $usuarioId, ?int $equipoId): bool
    {
        $operadorId = $equipoId === null ? null : $this->equipos->integrantes($equipoId)?->operadorId;

        return $this->nombreVisible->operadorVisible($proveedor, $operadorId)?->usuarioId === $usuarioId;
    }
}
