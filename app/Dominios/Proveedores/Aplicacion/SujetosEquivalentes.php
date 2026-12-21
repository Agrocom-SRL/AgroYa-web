<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Contratos\SujetosEquivalentesDeProveedor;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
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
 *
 * Desde la F-A del ADR 0100 esto lo consume Verificacion, que no conoce `TipoSujetoProveedor` ni los modelos
 * de Proveedores: por eso se expone por el contrato {@see SujetosEquivalentesDeProveedor}, en `string` como el
 * resto de los contratos de este módulo, y no con el enum de Proveedores en la firma pública. Dentro de este
 * módulo, {@see ResolverAprobacion} (ADR 0096, punto 2: una sola
 * aprobación por independiente) usa en cambio {@see otro()}, tipado con `TipoSujetoProveedor`.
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
     * El otro lado de la misma persona —proveedor↔operador— si `$tipo`/`$id` es un independiente; `null` para
     * un operador de una empresa o de Agrocom (sin fila de proveedor propia).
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
}
