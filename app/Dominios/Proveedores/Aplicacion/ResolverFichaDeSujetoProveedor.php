<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Contratos\FichaDeSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;

/**
 * Lo mínimo de la ficha de un proveedor o un operador para otro módulo (`Verificacion`, que resuelve a quién
 * avisarle de un documento y lo etiqueta en la cola del panel). Promovida en la F-A del ADR 0100 desde lo que antes
 * resolvía `Verificacion\Aplicacion\ResolverSujeto` leyendo `Proveedor`/`Operador` directo.
 */
final class ResolverFichaDeSujetoProveedor implements FichaDeSujetoProveedor
{
    public function __construct(private readonly LecturaCuentas $cuentas) {}

    public function de(string $sujetoTipo, int $sujetoId): ?array
    {
        return match ($sujetoTipo) {
            'proveedor' => $this->deProveedor($sujetoId),
            'operador' => $this->deOperador($sujetoId),
            default => null,
        };
    }

    /** @return array{proveedor_id: int, nombre: string, usuario_id: int|null, usuarios_a_avisar: list<int>, estado: string, en_espera: bool}|null */
    private function deProveedor(int $id): ?array
    {
        $proveedor = Proveedor::query()->find($id);

        if ($proveedor === null) {
            return null;
        }

        return [
            'proveedor_id' => $proveedor->id,
            'nombre' => $proveedor->razon_social,
            'usuario_id' => $proveedor->usuario_titular_id,
            'usuarios_a_avisar' => $this->cuentasUnicas([$proveedor->usuario_titular_id]),
            'estado' => $proveedor->estado->value,
            'en_espera' => $proveedor->en_espera_desde !== null,
        ];
    }

    /** @return array{proveedor_id: int, nombre: string, usuario_id: int|null, usuarios_a_avisar: list<int>, estado: string, en_espera: bool}|null */
    private function deOperador(int $id): ?array
    {
        $operador = Operador::query()->with('proveedor')->find($id);

        if ($operador === null) {
            return null;
        }

        return [
            'proveedor_id' => $operador->proveedor_id,
            'nombre' => $this->nombreDeCuenta($operador->usuario_id),
            'usuario_id' => $operador->usuario_id,
            'usuarios_a_avisar' => $this->cuentasUnicas([$operador->usuario_id, $operador->proveedor->usuario_titular_id]),
            'estado' => $operador->estado->value,
            'en_espera' => $operador->en_espera_desde !== null,
        ];
    }

    /**
     * @param  list<int|null>  $ids
     * @return list<int>
     */
    private function cuentasUnicas(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn (?int $id): bool => $id !== null)));
    }

    private function nombreDeCuenta(int $usuarioId): string
    {
        return ($this->cuentas->porIds([$usuarioId])[$usuarioId] ?? null)->nombre ?? "#{$usuarioId}";
    }
}
