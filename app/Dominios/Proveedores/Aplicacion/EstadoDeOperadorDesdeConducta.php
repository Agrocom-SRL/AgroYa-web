<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Indicadores\Contratos\CambioDeEstadoDeCuenta;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;

final class EstadoDeOperadorDesdeConducta implements CambioDeEstadoDeCuenta
{
    public function __construct(private readonly ResolverAprobacion $resolver) {}

    public function tipo(): string
    {
        return 'operador';
    }

    public function suspender(int $id, string $motivo, int $actorUsuarioId): bool
    {
        if (Operador::query()->find($id)?->estado !== EstadoAprobacion::Aprobado) {
            return false;
        }
        $this->resolver->ejecutar(TipoSujeto::Operador, $id, AccionAprobacion::Suspender, $actorUsuarioId, $motivo);

        return true;
    }

    public function reactivar(int $id, ?int $actorUsuarioId): void
    {
        if (Operador::query()->find($id)?->estado === EstadoAprobacion::Suspendido) {
            $this->resolver->ejecutar(TipoSujeto::Operador, $id, AccionAprobacion::Rehabilitar, $actorUsuarioId);
        }
    }
}
