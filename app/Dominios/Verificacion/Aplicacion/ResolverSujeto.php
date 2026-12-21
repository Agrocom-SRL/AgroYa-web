<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Proveedores\Contratos\FichaDeSujetoProveedor;
use App\Dominios\Solicitudes\Contratos\LecturaDeFichaDeCliente;
use App\Dominios\Verificacion\Dominio\TipoSujeto;

/**
 * Resuelve «de qué sujeto es este documento»: nombre, proveedor y a quién
 * avisar. Un documento apunta a su sujeto por (`sujeto_tipo`, `sujeto_id`) sin
 * FK (cuatro tablas de dos módulos); acá se deshace esa indirección. El dron se pregunta por contrato a `Flota`,
 * y el proveedor y el operador, por contrato a `Proveedores` ({@see FichaDeSujetoProveedor}, desde la F-A del ADR
 * 0100: antes de esa fase esta clase vivía en `Proveedores` y leía `Proveedor`/`Operador` directo).
 */
final class ResolverSujeto
{
    public function __construct(
        private readonly LecturaDrones $drones,
        private readonly LecturaDeFichaDeCliente $clientes,
        private readonly FichaDeSujetoProveedor $proveedores,
    ) {}

    public function ejecutar(TipoSujeto $tipo, int $id): ?SujetoResuelto
    {
        return match ($tipo) {
            TipoSujeto::Proveedor, TipoSujeto::Operador => $this->deProveedorOOperador($tipo, $id),
            TipoSujeto::Dron => $this->deDron($id),
            TipoSujeto::Cliente => $this->deCliente($id),
        };
    }

    private function deProveedorOOperador(TipoSujeto $tipo, int $id): ?SujetoResuelto
    {
        $ficha = $this->proveedores->de($tipo->value, $id);

        return $ficha === null ? null : new SujetoResuelto(
            $tipo, $id, $ficha['proveedor_id'], $ficha['nombre'], $ficha['usuarios_a_avisar'], $ficha['estado'],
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

        $dueno = $this->proveedores->de('proveedor', $dron->duenoProveedorId);

        return new SujetoResuelto(
            TipoSujeto::Dron, $dron->id, $dron->duenoProveedorId, $dron->etiqueta(),
            $this->cuentasUnicas([$dueno['usuario_id'] ?? null]), $dron->estado,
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
}
