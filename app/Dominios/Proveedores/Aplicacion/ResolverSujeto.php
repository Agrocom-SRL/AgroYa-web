<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Contratos\LecturaDeFichaDeCliente;

/**
 * Resuelve «de qué sujeto es este documento»: nombre, proveedor y a quién
 * avisar. Un documento apunta a su sujeto por (`sujeto_tipo`, `sujeto_id`) sin
 * FK (cuatro tablas de dos módulos); acá se deshace esa indirección. El dron se
 * pregunta por contrato a `Flota`.
 */
final class ResolverSujeto
{
    public function __construct(
        private readonly LecturaCuentas $cuentas,
        private readonly LecturaDrones $drones,
        private readonly LecturaDeFichaDeCliente $clientes,
    ) {}

    public function ejecutar(TipoSujeto $tipo, int $id): ?SujetoResuelto
    {
        return match ($tipo) {
            TipoSujeto::Proveedor => $this->deProveedor($id),
            TipoSujeto::Operador => $this->deOperador($id),
            TipoSujeto::Dron => $this->deDron($id),
            TipoSujeto::Cliente => $this->deCliente($id),
        };
    }

    private function deProveedor(int $id): ?SujetoResuelto
    {
        $proveedor = Proveedor::query()->find($id);

        return $proveedor === null ? null : new SujetoResuelto(
            TipoSujeto::Proveedor, $proveedor->id, $proveedor->id, $proveedor->razon_social,
            $this->cuentasUnicas([$proveedor->usuario_titular_id]), $proveedor->estado->value,
        );
    }

    private function deOperador(int $id): ?SujetoResuelto
    {
        $operador = Operador::query()->with('proveedor')->find($id);

        return $operador === null ? null : new SujetoResuelto(
            TipoSujeto::Operador, $operador->id, $operador->proveedor_id,
            $this->nombreDeCuenta($operador->usuario_id), $this->cuentasUnicas([$operador->usuario_id, $operador->proveedor->usuario_titular_id]),
            $operador->estado->value,
        );
    }

    /** El cliente no pertenece a un proveedor: se avisa a su propia cuenta. */
    private function deCliente(int $id): ?SujetoResuelto
    {
        $ficha = $this->clientes->de($id);

        return $ficha === null ? null : new SujetoResuelto(TipoSujeto::Cliente, $id, null, $ficha['nombre'], [$ficha['usuario_id']], $ficha['estado']);
    }

    private function deDron(int $id): ?SujetoResuelto
    {
        $dron = $this->drones->dron($id);

        if ($dron === null) {
            return null;
        }

        $dueno = Proveedor::query()->find($dron->duenoProveedorId);

        return new SujetoResuelto(
            TipoSujeto::Dron, $dron->id, $dron->duenoProveedorId, $dron->etiqueta(),
            $this->cuentasUnicas([$dueno?->usuario_titular_id]), $dron->estado,
        );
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
