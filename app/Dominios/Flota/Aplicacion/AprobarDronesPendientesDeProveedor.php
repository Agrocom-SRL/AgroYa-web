<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Flota\Aplicacion\MaquinaEstados\MaquinaEstadosFotoDeDron;
use App\Dominios\Flota\Contratos\AprobacionEnCascadaDeDrones;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;

/**
 * Implementación de {@see AprobacionEnCascadaDeDrones} (ADR 0101, decisión del dueño del 2026-12-21): la
 * invoca el oyente de `EstadoDeAprobacionCambiado` que cablea `FlotaServiceProvider::boot()` cuando
 * `Proveedores` aprueba a un operador (o al proveedor independiente sincronizado con él, ADR 0096 punto 2).
 */
final class AprobarDronesPendientesDeProveedor implements AprobacionEnCascadaDeDrones
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly MaquinaEstadosFotoDeDron $fotosEstados,
        private readonly ResolverAprobacionDron $aprobacionDron,
    ) {}

    public function aprobarPendientesDe(int $proveedorId, int $actorUsuarioId, string $motivo, ?int $operadorAprobadoId = null): void
    {
        $operadores = $this->proveedores->operadoresDe($proveedorId);

        if ($operadores === []) {
            return;
        }

        $consulta = Dron::query()
            ->where('dueno_proveedor_id', $proveedorId)
            ->where('estado', EstadoAprobacion::Pendiente->value);

        // Con una única cuenta operador vigente no hay ambigüedad: son todos sus drones pendientes. Con más
        // de una (enmienda del 2026-12-21: un operador puede tener más de un dron), la cascada es solo de
        // quien se aprobó; sin saber cuál fue no hay «sus drones» de uno solo, y no se toca nada.
        if (count($operadores) > 1) {
            $usuarioAprobado = null;

            foreach ($operadores as $operador) {
                if ($operador->id === $operadorAprobadoId) {
                    $usuarioAprobado = $operador->usuarioId;

                    break;
                }
            }

            if ($usuarioAprobado === null) {
                return;
            }

            $consulta->where('created_by', $usuarioAprobado);
        }

        $pendientes = $consulta->get();

        foreach ($pendientes as $dron) {
            $this->fotosEstados->aprobarEnRevision($dron->id, $actorUsuarioId);
            $this->aprobacionDron->ejecutar($dron->id, AccionAprobacion::Aprobar, $actorUsuarioId, $motivo, OrigenCambio::Administrador);
        }
    }
}
