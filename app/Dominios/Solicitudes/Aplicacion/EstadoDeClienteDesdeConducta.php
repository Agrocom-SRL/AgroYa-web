<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Indicadores\Contratos\CambioDeEstadoDeCuenta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;

final class EstadoDeClienteDesdeConducta implements CambioDeEstadoDeCuenta
{
    public function __construct(private readonly CambiarEstadoDeCliente $cambiar) {}

    public function tipo(): string
    {
        return 'cliente';
    }

    public function suspender(int $id, string $motivo, int $actorUsuarioId): void
    {
        if (Cliente::query()->find($id)?->estado === EstadoAprobacion::Aprobado) {
            $this->cambiar->suspender($id, $motivo, $actorUsuarioId);
        }
    }

    public function reactivar(int $id, ?int $actorUsuarioId): void
    {
        if (Cliente::query()->find($id)?->estado === EstadoAprobacion::Suspendido) {
            $this->cambiar->reactivar($id, $actorUsuarioId);
        }
    }
}
