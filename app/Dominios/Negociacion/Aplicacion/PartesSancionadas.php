<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\LecturaEstadoDeCliente;

/**
 * Si una parte del mercado está sancionada (ADR 0058): suspendida, dada de baja o con una restricción vigente. Se pregunta por
 * la contraparte de quien actúa; lo que se le responde nunca dice por qué.
 */
final class PartesSancionadas
{
    private const array ESTADOS = [EstadoAprobacion::Suspendido, EstadoAprobacion::Baja];

    public function __construct(
        private readonly RestriccionesDeCuenta $restricciones,
        private readonly LecturaEstadoDeCliente $clientes,
        private readonly LecturaProveedores $proveedores,
        private readonly LecturaIntegrantesDeEquipo $equipos,
    ) {}

    public function cliente(int $usuarioId): bool
    {
        return in_array($this->clientes->deLaCuenta($usuarioId), self::ESTADOS, true)
            || $this->restricciones->restriccionVigente($usuarioId) !== null;
    }

    /** El proveedor de una oferta: su ficha, su cuenta titular y el operador del equipo ofertado. */
    public function proveedor(int $proveedorId, ?int $equipoId): bool
    {
        $proveedor = $this->proveedores->proveedor($proveedorId);
        $integrantes = $equipoId === null ? null : $this->equipos->integrantes($equipoId);
        $operador = $integrantes === null ? null : $this->proveedores->operador($integrantes->operadorId);

        foreach ([$proveedor?->estado, $operador?->estado] as $estado) {
            if ($estado !== null && in_array(EstadoAprobacion::from($estado), self::ESTADOS, true)) {
                return true;
            }
        }

        foreach (array_unique(array_filter([$proveedor?->usuarioTitularId, $operador?->usuarioId])) as $usuarioId) {
            if ($this->restricciones->restriccionVigente($usuarioId) !== null) {
                return true;
            }
        }

        return false;
    }
}
