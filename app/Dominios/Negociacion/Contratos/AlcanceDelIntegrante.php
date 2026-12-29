<?php

namespace App\Dominios\Negociacion\Contratos;

use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;
use Illuminate\Support\Facades\DB;

/**
 * Qué ofertas y trabajos de un proveedor son de una cuenta. El titular responde por todos. Un integrante, solo por los suyos:
 * aquellos cuyo equipo opera y, sin equipo, los que ofertó él (autor de la primera oferta del proveedor en la negociación).
 * Si no se puede saber, son del titular: ante la duda, eliminar una cuenta no toca lo de otro.
 */
final class AlcanceDelIntegrante
{
    public function __construct(
        private readonly LecturaIntegrantesDeEquipo $equipos,
        private readonly LecturaProveedores $proveedores,
        private readonly NombreVisibleDelProveedor $nombreVisible,
    ) {}

    public function leCorresponde(DatosProveedor $proveedor, int $usuarioId, ?int $equipoId, int $solicitudId): bool
    {
        if ($proveedor->usuarioTitularId === $usuarioId) {
            return true;
        }

        $operadorId = $equipoId === null ? null : $this->equipos->integrantes($equipoId)?->operadorId;
        $operador = $operadorId === null ? null : $this->proveedores->operador($operadorId);

        if ($operador !== null && $operador->proveedorId === $proveedor->id) {
            return $operador->usuarioId === $usuarioId;
        }

        $autor = DB::table('neg_ofertas')
            ->where('solicitud_id', $solicitudId)
            ->where('proveedor_id', $proveedor->id)
            ->where('autor', 'proveedor')
            ->orderBy('id')
            ->value('created_by');

        return $autor !== null && (int) $autor === $usuarioId;
    }

    /**
     * ¿El nombre que las apps mostraron en una oferta de este equipo es el de la cuenta? Sirve para borrar ese nombre, no para
     * decidir de quién es el trabajo ({@see NombreVisibleDelProveedor::operadorVisible()}).
     */
    public function esElNombreMostrado(DatosProveedor $proveedor, int $usuarioId, ?int $equipoId): bool
    {
        $operadorId = $equipoId === null ? null : $this->equipos->integrantes($equipoId)?->operadorId;

        return $this->nombreVisible->operadorVisible($proveedor, $operadorId)?->usuarioId === $usuarioId;
    }
}
