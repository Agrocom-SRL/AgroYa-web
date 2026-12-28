<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cuáles son «sus drones» para un operador (ADR 0101 y 0103). Con una única cuenta operador, todos los del proveedor; con varias,
 * los que registró él y los que ya están en un equipo abierto suyo.
 */
final class DronesDelOperador
{
    public function __construct(private readonly LecturaProveedores $proveedores) {}

    /** @return Builder<Dron> */
    public function consulta(int $proveedorId, ?int $operadorId): Builder
    {
        $consulta = Dron::query()->where('dueno_proveedor_id', $proveedorId);

        if ($operadorId === null || count($this->proveedores->operadoresDe($proveedorId)) <= 1) {
            return $consulta;
        }

        $usuarioId = $this->proveedores->operador($operadorId)?->usuarioId;

        return $consulta->where(static fn (Builder $interna) => $interna
            ->where('created_by', $usuarioId)
            ->orWhereIn('id', Equipo::query()->where('operador_id', $operadorId)->whereNull('vigente_hasta')->select('dron_id')));
    }
}
