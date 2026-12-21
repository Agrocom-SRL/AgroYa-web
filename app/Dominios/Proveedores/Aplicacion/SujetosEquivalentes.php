<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/**
 * Un proveedor independiente es su propio operador (ADR 0028, punto de `TipoProveedor::titularEsOperador()`): la
 * misma persona, la misma cuenta, dos filas —`prv_proveedores` y `prv_operadores`— porque cada una tiene su
 * propia máquina de estado (ADR 0096, F5/F6: la ficha única del panel ya las muestra juntas, pero no las
 * fusiona). Un documento que se sube con cualquiera de los dos sujetos —la app siempre sube con `proveedor`
 * (su propio `GET /api/proveedores/mi`); el panel, desde la ficha de Operadores, puede subir con `operador`—
 * tiene que contar para los dos: lo que falta, la verificación, la aprobación, el equipo apto y el reenvío a
 * revisión se calculan sobre el mismo conjunto de documentos, sin importar bajo qué sujeto quedaron.
 *
 * Un operador de una empresa (`tercero`) o de Agrocom (`propio`) no tiene fila de proveedor propia: no hay
 * nada que unificar, y esto no le agrega ni le quita documentos.
 */
final class SujetosEquivalentes
{
    /**
     * Los pares (sujeto_tipo, sujeto_id) cuyos documentos cuentan como los de este sujeto: siempre el propio
     * y, si es la persona de un proveedor independiente, también el otro lado (proveedor con operador, u
     * operador con proveedor) de esa misma persona.
     *
     * @return list<array{tipo: TipoSujeto, id: int}>
     */
    public function de(TipoSujeto $tipo, int $id): array
    {
        $propio = ['tipo' => $tipo, 'id' => $id];

        $otro = match ($tipo) {
            TipoSujeto::Operador => $this->proveedorDelOperadorIndependiente($id),
            TipoSujeto::Proveedor => $this->operadorDelProveedorIndependiente($id),
            TipoSujeto::Dron, TipoSujeto::Cliente => null,
        };

        return $otro === null ? [$propio] : [$propio, $otro];
    }

    /** @return array{tipo: TipoSujeto, id: int}|null */
    private function proveedorDelOperadorIndependiente(int $operadorId): ?array
    {
        $operador = Operador::query()->with('proveedor')->find($operadorId);

        if ($operador === null || $operador->proveedor->tipo !== TipoProveedor::Independiente) {
            return null;
        }

        return ['tipo' => TipoSujeto::Proveedor, 'id' => $operador->proveedor_id];
    }

    /** @return array{tipo: TipoSujeto, id: int}|null */
    private function operadorDelProveedorIndependiente(int $proveedorId): ?array
    {
        $proveedor = Proveedor::query()->find($proveedorId);

        if ($proveedor === null || $proveedor->tipo !== TipoProveedor::Independiente) {
            return null;
        }

        // Un independiente no suma otros operadores (RegistrarOperador::registrarEn()): hay a lo sumo uno, el suyo.
        $operador = Operador::query()->where('proveedor_id', $proveedorId)->first();

        return $operador === null ? null : ['tipo' => TipoSujeto::Operador, 'id' => $operador->id];
    }
}
