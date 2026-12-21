<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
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

    /** @return array{proveedor_id: int, nombre: string, usuario_id: int|null, usuarios_a_avisar: list<int>, estado: string, motivo_estado: ?string, verificada_por_oficina: bool, en_espera: bool}|null */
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
            'motivo_estado' => $this->motivo($proveedor->estado, $proveedor->motivo_estado),
            // El titular de un proveedor no tiene verificación por oficina (`prv_proveedores` no tiene esa columna, a diferencia de `prv_operadores`).
            'verificada_por_oficina' => false,
            'en_espera' => $proveedor->en_espera_desde !== null,
        ];
    }

    /** @return array{proveedor_id: int, nombre: string, usuario_id: int|null, usuarios_a_avisar: list<int>, estado: string, motivo_estado: ?string, verificada_por_oficina: bool, en_espera: bool}|null */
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
            'motivo_estado' => $this->motivo($operador->estado, $operador->motivo_estado),
            'verificada_por_oficina' => $operador->verificada_por_oficina_en !== null,
            'en_espera' => $operador->en_espera_desde !== null,
        ];
    }

    /** Como `LecturaDeDatosPropiosDelProveedorEloquent::motivo()`: el motivo solo vale con la cuenta rechazada, suspendida o dada de baja. */
    private function motivo(EstadoAprobacion $estado, ?string $motivo): ?string
    {
        return $estado === EstadoAprobacion::Aprobado || $estado === EstadoAprobacion::Pendiente ? null : $motivo;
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
