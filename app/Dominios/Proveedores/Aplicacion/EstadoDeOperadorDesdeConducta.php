<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Indicadores\Contratos\CambioDeEstadoDeCuenta;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\HistorialEstado;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;

final class EstadoDeOperadorDesdeConducta implements CambioDeEstadoDeCuenta
{
    public function __construct(private readonly ResolverAprobacion $resolver, private readonly VerificacionDocumental $documentos) {}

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

    public function marca(int $id): string
    {
        return (int) HistorialEstado::query()->where('sujeto_tipo', TipoSujeto::Operador->value)->where('sujeto_id', $id)->max('id').'|'.implode(',', $this->documentos->faltantes('operador', $id));
    }

    public function sigueVigente(int $id, string $marca): bool
    {
        [$historial, $faltaban] = array_pad(explode('|', $marca, 2), 2, '');

        return (int) HistorialEstado::query()->where('sujeto_tipo', TipoSujeto::Operador->value)->where('sujeto_id', $id)->max('id') === (int) $historial
            && array_diff($this->documentos->faltantes('operador', $id), explode(',', $faltaban)) === [];
    }
}
