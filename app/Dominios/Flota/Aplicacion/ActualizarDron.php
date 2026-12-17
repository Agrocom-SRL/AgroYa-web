<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;

/**
 * El titular corrige la ficha de un dron suyo mientras espera revisión
 * (`pendiente`) o tras un rechazo. Un dron aprobado no se edita: cambiar su
 * marca, modelo o capacidad invalidaría lo que el administrador revisó, y un dron
 * distinto se registra como dron nuevo. El alcance es el dueño del dron (nunca
 * un dron ajeno, aunque se adivine el id).
 */
final class ActualizarDron
{
    public function __construct(private readonly LecturaProveedores $proveedores) {}

    /**
     * @param  array{marca: string, modelo: string, capacidad_tanque_l: string}  $datos
     *
     * @throws OperacionDeFlotaInvalida si el dron no es del titular o ya no se puede editar.
     */
    public function ejecutar(int $actorUsuarioId, int $dronId, array $datos): Dron
    {
        $proveedor = $this->proveedores->proveedorDelTitular($actorUsuarioId) ?? throw OperacionDeFlotaInvalida::sinProveedor();

        $dron = Dron::query()->where('dueno_proveedor_id', $proveedor->id)->find($dronId) ?? throw OperacionDeFlotaInvalida::dronAjeno();

        if (! in_array($dron->estado, [EstadoAprobacion::Pendiente, EstadoAprobacion::Rechazado], true)) {
            throw OperacionDeFlotaInvalida::dronNoEditable();
        }

        $dron->fill([
            'marca' => $datos['marca'],
            'modelo' => $datos['modelo'],
            'capacidad_tanque_l' => $datos['capacidad_tanque_l'],
        ]);
        $dron->updated_by = $actorUsuarioId;

        $dron->save();

        return $dron->refresh();
    }
}
