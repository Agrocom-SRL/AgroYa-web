<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Indicadores\Contratos\CambioDeEstadoDeCuenta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\ClienteHistorialEstado;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;

final class EstadoDeClienteDesdeConducta implements CambioDeEstadoDeCuenta
{
    public function __construct(private readonly CambiarEstadoDeCliente $cambiar, private readonly VerificacionDocumental $documentos) {}

    public function tipo(): string
    {
        return 'cliente';
    }

    public function suspender(int $id, string $motivo, int $actorUsuarioId): bool
    {
        if (Cliente::query()->find($id)?->estado !== EstadoAprobacion::Aprobado) {
            return false;
        }
        $this->cambiar->suspender($id, $motivo, $actorUsuarioId);

        return true;
    }

    public function reactivar(int $id, ?int $actorUsuarioId): void
    {
        if (Cliente::query()->find($id)?->estado === EstadoAprobacion::Suspendido) {
            $this->cambiar->reactivar($id, $actorUsuarioId);
        }
    }

    public function marca(int $id): string
    {
        return (int) ClienteHistorialEstado::query()->where('cliente_id', $id)->max('id').'|'.implode(',', $this->documentos->faltantes('cliente', $id));
    }

    public function sigueVigente(int $id, string $marca): bool
    {
        [$historial, $faltaban] = array_pad(explode('|', $marca, 2), 2, '');

        return (int) ClienteHistorialEstado::query()->where('cliente_id', $id)->max('id') === (int) $historial
            && array_diff($this->documentos->faltantes('cliente', $id), explode(',', $faltaban)) === [];
    }
}
