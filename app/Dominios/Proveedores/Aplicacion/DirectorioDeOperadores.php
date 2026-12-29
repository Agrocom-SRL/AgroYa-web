<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Indicadores\Contratos\DirectorioDeSujetos;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/** Lo del proveedor (reclamos, calificaciones a la empresa) se le cuenta solo a la cuenta titular. */
final class DirectorioDeOperadores implements DirectorioDeSujetos
{
    public function tipo(): string
    {
        return 'operador';
    }

    public function usuarios(): array
    {
        return array_values(Operador::query()->pluck('usuario_id')->map(fn ($id): int => (int) $id)->unique()->all());
    }

    public function sujeto(int $usuarioId): ?SujetoDelIndicador
    {
        $operador = Operador::query()->where('usuario_id', $usuarioId)->orderByDesc('id')->first(['id']);

        if ($operador === null) {
            return null;
        }

        $proveedor = Proveedor::query()->where('usuario_titular_id', $usuarioId)->first(['id']);

        return new SujetoDelIndicador($usuarioId, $this->tipo(), proveedorId: $proveedor?->id, operadorId: $operador->id);
    }

    public function usuarioDe(string $entidad, int $id): ?int
    {
        return match ($entidad) {
            'proveedor' => Proveedor::query()->whereKey($id)->first(['usuario_titular_id'])?->usuario_titular_id,
            'operador' => Operador::query()->whereKey($id)->first(['usuario_id'])?->usuario_id,
            default => null,
        };
    }
}
