<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Contratos\SujetosEquivalentesDeProveedor;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/**
 * Esta clase resuelve DOS equivalencias distintas, que no son la misma regla aunque compartan el mismo dato
 * (`prv_operadores.usuario_id = prv_proveedores.usuario_titular_id`), y por eso tienen cada una su propio
 * método — mezclarlas fue el bug corregido en la enmienda del 2026-12-21 (noche) al ADR 0101, punto 3:
 *
 * - **Documentos** ({@see de()}, para fuera del módulo por {@see SujetosEquivalentesDeProveedor}; adentro,
 *   {@see otroParaDocumentos()}): cuentan los documentos de la persona sin importar bajo qué sujeto quedaron,
 *   para cualquier proveedor cuyo titular es también uno de sus propios operadores — siempre el independiente
 *   (ADR 0028: es su único operador) y, desde la enmienda del 2026-12-21 (tarde) al ADR 0101 (punto 3), también
 *   un `tercero` o `propio` en ese mismo caso — el mismo criterio inequívoco que usa la migración
 *   `..._migra_documentos_de_proveedor_tercero_propio_a_operador`. Un documento que se sube con cualquiera de
 *   los dos sujetos —la app siempre sube con `proveedor` (su propio `GET /api/proveedores/mi`); el panel, desde
 *   la ficha de Operadores, puede subir con `operador`— tiene que contar para los dos: lo que falta, la
 *   verificación, la aprobación y el equipo apto se calculan sobre el mismo conjunto de documentos.
 *
 * - **Sincronización de estado** ({@see otro()}, que usa {@see ResolverAprobacion} para la aprobación única
 *   del ADR 0096 punto 2, y por lo tanto también el reenvío automático que dispara sobre ella
 *   `ReenviarSiEstaCompleto`): sigue siendo **solo para el independiente** (`TipoProveedor::Independiente`),
 *   exactamente como antes de esta clase generalizar nada. Un `tercero` o `propio` tiene máquinas de estado
 *   separadas para la empresa y para cada uno de sus operadores, titular incluido: aprobar, rechazar o
 *   reenviar al operador titular de un `tercero` NO debe tocar el estado de la empresa, ni al revés. Además
 *   de romper con `TransicionDeAprobacionInvalida` en cuanto los dos lados no están en el mismo estado (el
 *   caso normal de un `tercero`/`propio` recién migrado), suspender o desaprobar la EMPRESA por su titular
 *   dejaría sin ofertas a los DEMÁS operadores de esa empresa (Flota exige el proveedor aprobado para
 *   cualquiera de sus equipos, en `AptitudDeEquipo`) — algo que nadie pidió. No se referencia esa clase por
 *   `use`/`{@see}` a propósito: este módulo no depende de Flota (ADR 0003, regla 2).
 *
 * Un operador de una empresa o de Agrocom cuyo titular NO es también uno de sus operadores (el caso más común
 * de un `tercero`: lleva la empresa pero no opera) no tiene equivalente de ningún tipo: no hay nada que
 * unificar, y esto no le agrega ni le quita documentos ni le sincroniza ningún estado.
 */
final class SujetosEquivalentes implements SujetosEquivalentesDeProveedor
{
    public function de(string $sujetoTipo, int $sujetoId): array
    {
        $propio = ['tipo' => $sujetoTipo, 'id' => $sujetoId];
        $tipo = TipoSujetoProveedor::tryFrom($sujetoTipo);
        $otro = $tipo === null ? null : $this->otroParaDocumentos($tipo, $sujetoId);

        return $otro === null ? [$propio] : [$propio, ['tipo' => $otro['tipo']->value, 'id' => $otro['id']]];
    }

    /**
     * El otro lado de la misma persona —proveedor↔operador— SOLO si `$tipo`/`$id` es la cuenta de un
     * proveedor independiente (ADR 0028, punto de `TipoProveedor::titularEsOperador()`); `null` para
     * cualquier operador o proveedor de un `tercero` o `propio`, titular incluido. Lo usa
     * {@see ResolverAprobacion} para la sincronización de estado (ADR 0096, punto 2): no generalizar esto a
     * `tercero`/`propio` es intencional, ver el docblock de la clase.
     *
     * @return array{tipo: TipoSujetoProveedor, id: int}|null
     */
    public function otro(TipoSujetoProveedor $tipo, int $id): ?array
    {
        $par = match ($tipo) {
            TipoSujetoProveedor::Operador => $this->proveedorDelOperadorIndependiente($id),
            TipoSujetoProveedor::Proveedor => $this->operadorDelProveedorIndependiente($id),
        };

        return $par === null ? null : ['tipo' => TipoSujetoProveedor::from($par['tipo']), 'id' => $par['id']];
    }

    /**
     * El otro lado de la misma persona —proveedor↔operador— para cualquier `$tipo`/`$id` cuyo titular es
     * también uno de sus propios operadores, sin importar `TipoProveedor` (independiente, tercero o propio);
     * `null` para un operador cuyo titular no es él. Solo para la equivalencia de DOCUMENTOS, ver {@see de()}
     * y el docblock de la clase — nunca para sincronizar estado.
     *
     * @return array{tipo: TipoSujetoProveedor, id: int}|null
     */
    private function otroParaDocumentos(TipoSujetoProveedor $tipo, int $id): ?array
    {
        $par = match ($tipo) {
            TipoSujetoProveedor::Operador => $this->proveedorDelOperadorTitular($id),
            TipoSujetoProveedor::Proveedor => $this->operadorDelProveedorTitular($id),
        };

        return $par === null ? null : ['tipo' => TipoSujetoProveedor::from($par['tipo']), 'id' => $par['id']];
    }

    /** @return array{tipo: string, id: int}|null */
    private function proveedorDelOperadorIndependiente(int $operadorId): ?array
    {
        $operador = Operador::query()->with('proveedor')->find($operadorId);

        if ($operador === null || $operador->proveedor->tipo !== TipoProveedor::Independiente) {
            return null;
        }

        return ['tipo' => TipoSujetoProveedor::Proveedor->value, 'id' => $operador->proveedor_id];
    }

    /** @return array{tipo: string, id: int}|null */
    private function operadorDelProveedorIndependiente(int $proveedorId): ?array
    {
        $proveedor = Proveedor::query()->find($proveedorId);

        if ($proveedor === null || $proveedor->tipo !== TipoProveedor::Independiente) {
            return null;
        }

        // Un independiente no suma otros operadores (RegistrarOperador::registrarEn()): hay a lo sumo uno, el suyo.
        $operador = Operador::query()->where('proveedor_id', $proveedorId)->first();

        return $operador === null ? null : ['tipo' => TipoSujetoProveedor::Operador->value, 'id' => $operador->id];
    }

    /**
     * El proveedor equivalente de este operador, cuando es la misma persona que el titular de su proveedor
     * (`usuario_id = usuario_titular_id`): siempre para un independiente (ADR 0028, es su único operador) y,
     * desde la enmienda del 2026-12-21 (tarde) al ADR 0101 (punto 3), también para un `tercero` o `propio` cuyo
     * titular además opera su propio dron. `null` para cualquier otro operador de la empresa. Solo para
     * DOCUMENTOS, ver {@see otroParaDocumentos()}.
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
     * de sus operadores (`propio` sin titular real, o un `tercero` que lleva la empresa pero no opera). Solo
     * para DOCUMENTOS, ver {@see otroParaDocumentos()}.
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
