<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Contratos\SujetosEquivalentesDeProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/**
 * Un operador que es, él mismo, el titular de su proveedor (`prv_operadores.usuario_id = prv_proveedores.usuario_titular_id`)
 * es la misma persona, la misma cuenta, en dos filas —`prv_proveedores` y `prv_operadores`— porque cada una tiene su
 * propia máquina de estado (ADR 0096, F5/F6: la ficha única del panel ya las muestra juntas, pero no las
 * fusiona). Siempre es así para un independiente (ADR 0028: es su único operador) y, desde la enmienda del
 * 2026-12-21 al ADR 0101 (punto 3), también para un `tercero` o `propio` cuyo titular además opera su propio
 * dron — el mismo criterio inequívoco que usa la migración `..._migra_documentos_de_proveedor_tercero_propio_a_operador`.
 * Un documento que se sube con cualquiera de los dos sujetos —la app siempre sube con `proveedor` (su propio
 * `GET /api/proveedores/mi`); el panel, desde la ficha de Operadores, puede subir con `operador`— tiene que
 * contar para los dos: lo que falta, la verificación, la aprobación, el equipo apto y el reenvío a revisión se
 * calculan sobre el mismo conjunto de documentos, sin importar bajo qué sujeto quedaron.
 *
 * Un operador de una empresa o de Agrocom cuyo titular NO es también uno de sus operadores (el caso más común
 * de un `tercero`: lleva la empresa pero no opera) no tiene equivalente: no hay nada que unificar, y esto no le
 * agrega ni le quita documentos.
 *
 * Desde la F-A del ADR 0100 esto lo consume Verificacion, que no conoce `TipoSujetoProveedor` ni los modelos
 * de Proveedores: por eso se expone por el contrato {@see SujetosEquivalentesDeProveedor}, en `string` como el
 * resto de los contratos de este módulo, y no con el enum de Proveedores en la firma pública. Dentro de este
 * módulo, {@see ResolverAprobacion} (ADR 0096, punto 2: una sola
 * aprobación por titular-operador) usa en cambio {@see otro()}, tipado con `TipoSujetoProveedor`.
 */
final class SujetosEquivalentes implements SujetosEquivalentesDeProveedor
{
    public function de(string $sujetoTipo, int $sujetoId): array
    {
        $propio = ['tipo' => $sujetoTipo, 'id' => $sujetoId];
        $tipo = TipoSujetoProveedor::tryFrom($sujetoTipo);
        $otro = $tipo === null ? null : $this->otro($tipo, $sujetoId);

        return $otro === null ? [$propio] : [$propio, ['tipo' => $otro['tipo']->value, 'id' => $otro['id']]];
    }

    /**
     * El otro lado de la misma persona —proveedor↔operador— si `$tipo`/`$id` es el titular de su proveedor y
     * también uno de sus propios operadores; `null` para un operador cuyo titular no es él (el caso más común
     * de un `tercero`, sin fila de proveedor propia que le corresponda).
     *
     * @return array{tipo: TipoSujetoProveedor, id: int}|null
     */
    public function otro(TipoSujetoProveedor $tipo, int $id): ?array
    {
        $par = match ($tipo) {
            TipoSujetoProveedor::Operador => $this->proveedorDelOperadorTitular($id),
            TipoSujetoProveedor::Proveedor => $this->operadorDelProveedorTitular($id),
        };

        return $par === null ? null : ['tipo' => TipoSujetoProveedor::from($par['tipo']), 'id' => $par['id']];
    }

    /**
     * El proveedor equivalente de este operador, cuando es la misma persona que el titular de su proveedor
     * (`usuario_id = usuario_titular_id`): siempre para un independiente (ADR 0028, es su único operador) y,
     * desde la enmienda del 2026-12-21 al ADR 0101 (punto 3), también para un `tercero` o `propio` cuyo titular
     * además opera su propio dron. `null` para cualquier otro operador de la empresa.
     *
     * @return array{tipo: string, id: int}|null
     */
    private function proveedorDelOperadorTitular(int $operadorId): ?array
    {
        $operador = Operador::query()->with('proveedor')->find($operadorId);

        if ($operador === null || $operador->proveedor->usuario_titular_id === null || $operador->usuario_id !== $operador->proveedor->usuario_titular_id) {
            return null;
        }

        return ['tipo' => TipoSujetoProveedor::Proveedor->value, 'id' => $operador->proveedor_id];
    }

    /**
     * El operador equivalente de este proveedor: el suyo cuyo `usuario_id` es el mismo que `usuario_titular_id`
     * — la misma persona (ver {@see proveedorDelOperadorTitular()}). `null` si el titular no es, él mismo, uno
     * de sus operadores (`propio` sin titular real, o un `tercero` que lleva la empresa pero no opera).
     *
     * @return array{tipo: string, id: int}|null
     */
    private function operadorDelProveedorTitular(int $proveedorId): ?array
    {
        $proveedor = Proveedor::query()->find($proveedorId);

        if ($proveedor === null || $proveedor->usuario_titular_id === null) {
            return null;
        }

        // A lo sumo un operador puede tener este `usuario_id` (es el titular, una sola cuenta).
        $operador = Operador::query()->where('proveedor_id', $proveedorId)->where('usuario_id', $proveedor->usuario_titular_id)->first();

        return $operador === null ? null : ['tipo' => TipoSujetoProveedor::Operador->value, 'id' => $operador->id];
    }
}
