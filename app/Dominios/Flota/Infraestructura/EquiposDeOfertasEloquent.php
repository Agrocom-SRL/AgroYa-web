<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Contratos\DatosEquipoApto;
use App\Dominios\Flota\Contratos\EquiposDeOfertas;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Implementación Eloquent de {@see EquiposDeOfertas}. Lee también los equipos retirados con borrado lógico al cambiar de dron. */
final class EquiposDeOfertasEloquent implements EquiposDeOfertas
{
    public function __construct(private readonly LecturaEquipos $equipos) {}

    public function disponible(int $proveedorId, int $equipoId): ?DatosEquipoApto
    {
        $aptos = $this->equipos->aptosDe($proveedorId);

        foreach ($aptos as $apto) {
            if ($apto->equipoId === $equipoId) {
                return $apto;
            }
        }

        $equipo = Equipo::withTrashed()->where('proveedor_id', $proveedorId)->find($equipoId);

        // Sin otro equipo apto del mismo operador no hubo un cambio de dron: el equipo se cerró o dejó de servir.
        if ($equipo === null || ! in_array($equipo->operador_id, array_map(static fn (DatosEquipoApto $apto): int => $apto->operadorId, $aptos), true)) {
            return null;
        }

        $dron = Dron::query()->find($equipo->dron_id);

        if ($dron === null || $dron->estado !== EstadoAprobacion::Aprobado || $this->loVuelaOtro($equipo)) {
            return null;
        }

        return new DatosEquipoApto($equipo->id, $equipo->proveedor_id, $equipo->operador_id, $equipo->dron_id, $dron->capacidad_tanque_l);
    }

    public function conLosMismosIntegrantes(int $equipoId): array
    {
        $equipo = Equipo::withTrashed()->find($equipoId);

        if ($equipo === null) {
            return [$equipoId];
        }

        return array_values(array_map('intval', Equipo::withTrashed()
            ->where(static fn (Builder $consulta) => $consulta->where('operador_id', $equipo->operador_id)->orWhere('dron_id', $equipo->dron_id))
            ->orderBy('id')
            ->pluck('id')
            ->all()));
    }

    private function loVuelaOtro(Equipo $equipo): bool
    {
        return Equipo::query()
            ->where('dron_id', $equipo->dron_id)
            ->where('operador_id', '!=', $equipo->operador_id)
            ->where(static fn (Builder $vigencia) => $vigencia->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', Carbon::today()))
            ->exists();
    }
}
