<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\SujetoCalificacion;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;
use App\Dominios\Solicitudes\Contratos\DatosServicio;

/**
 * A quiénes puede calificar el cliente en un servicio (ADR 0031): al proveedor que
 * lo prestó, y al operador del equipo. Los
 * ids salen de los contratos de `Solicitudes`, `Flota` y `Proveedores`.
 */
final class SujetosDelServicio
{
    public function __construct(
        private readonly NombreVisibleDelProveedor $nombreVisible,
        private readonly LecturaIntegrantesDeEquipo $equipos,
        private readonly LecturaProveedores $proveedores,
    ) {}

    /**
     * @return array<string, array{id: int, nombre: string}> por tipo de sujeto (`proveedor`, `operador`).
     */
    public function delLadoProveedor(DatosServicio $servicio): array
    {
        $sujetos = [];

        if ($servicio->proveedorId === null) {
            return $sujetos;
        }

        $proveedor = $this->proveedores->proveedor($servicio->proveedorId);
        $equipo = $servicio->equipoId === null ? null : $this->equipos->integrantes($servicio->equipoId);
        $nombre = $proveedor === null ? "#{$servicio->proveedorId}" : $this->nombreVisible->de($proveedor, $equipo?->operadorId);
        $sujetos[SujetoCalificacion::Proveedor->value] = ['id' => $servicio->proveedorId, 'nombre' => $nombre];

        if ($equipo !== null) {
            $sujetos[SujetoCalificacion::Operador->value] = [
                'id' => $equipo->operadorId,
                'nombre' => $this->proveedores->operador($equipo->operadorId)->nombre ?? "#{$equipo->operadorId}",
            ];
        }

        return $sujetos;
    }
}
