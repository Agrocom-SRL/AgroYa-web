<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Indicadores\Contratos\DirectorioDeSujetos;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;

/** Lo del proveedor (reclamos, calificaciones a la empresa) se le cuenta solo a la cuenta titular. */
final class DirectorioDeOperadores implements DirectorioDeSujetos
{
    public function __construct(private readonly LecturaCuentas $cuentas) {}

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
        $operador = Operador::query()->where('usuario_id', $usuarioId)->orderByDesc('id')->first(['id', 'estado']);

        if ($operador === null) {
            return null;
        }

        $proveedor = Proveedor::query()->where('usuario_titular_id', $usuarioId)->first(['id']);

        return new SujetoDelIndicador($usuarioId, $this->tipo(), proveedorId: $proveedor?->id, operadorId: $operador->id, suspendida: $operador->estado === EstadoAprobacion::Suspendido);
    }

    public function usuarioDe(string $entidad, int $id): ?int
    {
        return match ($entidad) {
            'proveedor' => Proveedor::query()->whereKey($id)->first(['usuario_titular_id'])?->usuario_titular_id,
            'operador' => Operador::query()->whereKey($id)->first(['usuario_id'])?->usuario_id,
            default => null,
        };
    }

    public function fichas(array $usuarioIds): array
    {
        $operadores = Operador::query()->whereIn('usuario_id', $usuarioIds)->orderBy('id')->get(['id', 'usuario_id', 'estado']);
        $nombres = $this->cuentas->porIds(array_values($operadores->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all()));

        return $operadores->mapWithKeys(fn (Operador $o): array => [(int) $o->usuario_id => [
            'id' => $o->id,
            'nombre' => $nombres[$o->usuario_id]->nombre ?? "#{$o->usuario_id}",
            'suspendible' => $o->estado === EstadoAprobacion::Aprobado,
        ]])->all();
    }

    public function buscar(string $texto): array
    {
        $patron = mb_strtolower($texto);

        return array_keys(array_filter(
            $this->cuentas->porIds($this->usuarios()),
            static fn (object $cuenta): bool => str_contains(mb_strtolower($cuenta->nombre), $patron),
        ));
    }
}
