<?php

namespace App\Dominios\Flota\Contratos;

use App\Dominios\Flota\Aplicacion\GarantizaEquipoDeIndependiente;
use App\Dominios\Flota\Aplicacion\ResolverAprobacionDron;

/**
 * Aprobación en cascada de los drones de un proveedor, para cuando aprobar a su operador aprueba también su
 * documentación y sus drones (decisión del dueño, 2026-12-21; ADR 0101). Con una única cuenta operador
 * vigente —un `independiente`, o un `tercero`/`propio` con un solo operador— aprueba todos los drones
 * pendientes del proveedor, igual que {@see GarantizaEquipoDeIndependiente}. Con más de una cuenta operador
 * (enmienda del 2026-12-21: un operador puede tener más de un dron) la cascada es por operador: si se sabe
 * cuál se aprobó (`$operadorAprobadoId`), aprueba solo los drones que esa cuenta registró
 * (`flo_drones.created_by`); si no se sabe cuál fue, no toca nada, porque no hay «sus drones» de uno sin esa
 * huella. `Proveedores` no escribe tablas de `Flota`: la pide reaccionando al evento
 * `EstadoDeAprobacionCambiado` (ver `FlotaServiceProvider::boot()`), nunca por una llamada directa.
 */
interface AprobacionEnCascadaDeDrones
{
    /**
     * Aprueba los drones `pendiente` del proveedor (los de la cuenta operador aprobada, si hace falta
     * distinguir): si a alguno le falta la foto obligatoria (ADR 0091), aprueba antes sus fotos
     * `en_revision`. Un dron sin ninguna foto subida no se aprueba —no se aprueba lo que no existe—, igual
     * que antes de esta cascada. Para cada dron que queda aprobado, dispara lo mismo que
     * {@see ResolverAprobacionDron}: su equipo automático, si corresponde.
     */
    public function aprobarPendientesDe(int $proveedorId, int $actorUsuarioId, string $motivo, ?int $operadorAprobadoId = null): void;
}
