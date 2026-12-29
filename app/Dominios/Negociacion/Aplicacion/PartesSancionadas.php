<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\LecturaEstadoDeCliente;

/**
 * Si una parte del mercado está sancionada (ADR 0058): suspendida, dada de baja o con una restricción vigente. A la otra
 * parte nunca se le dice por qué.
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

    /**
     * El lado del proveedor en un trato: su ficha, su cuenta titular y, con equipo, el operador que lo vuela. Vale igual para la
     * contraparte y para quien actúa: la sanción de una de sus cuentas frena a las demás.
     */
    public function proveedor(int $proveedorId, ?int $equipoId): bool
    {
        $proveedor = $this->proveedores->proveedor($proveedorId);

        if ($proveedor !== null && ($this->estadoSancionado($proveedor->estado) || $this->cuentaRestringida($proveedor->usuarioTitularId))) {
            return true;
        }

        $integrantes = $equipoId === null ? null : $this->equipos->integrantes($equipoId);

        return $integrantes !== null && $this->operador($integrantes->operadorId);
    }

    public function operador(int $operadorId): bool
    {
        $operador = $this->proveedores->operador($operadorId);

        return $operador !== null && ($this->estadoSancionado($operador->estado) || $this->cuentaRestringida($operador->usuarioId));
    }

    /** El estado suspendido o de baja de la ficha de operador con la que la cuenta actúa en ese proveedor, si lo está. */
    public function estadoDeOperadorSancionado(int $usuarioId, int $proveedorId): ?EstadoAprobacion
    {
        foreach ($this->proveedores->registrosDeCuenta($usuarioId)['operadores'] as $operadorId) {
            $operador = $this->proveedores->operador($operadorId);

            if ($operador !== null && $operador->proveedorId === $proveedorId && $this->estadoSancionado($operador->estado)) {
                return EstadoAprobacion::from($operador->estado);
            }
        }

        return null;
    }

    private function estadoSancionado(string $estado): bool
    {
        return in_array(EstadoAprobacion::from($estado), self::ESTADOS, true);
    }

    private function cuentaRestringida(?int $usuarioId): bool
    {
        return $usuarioId !== null && $this->restricciones->restriccionVigente($usuarioId) !== null;
    }
}
