<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Contratos\AlcanceDeSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/**
 * Qué sujetos puede gestionar una cuenta desde la app (invariante 5 de
 * CLAUDE.md aplicado a proveedores: la garantía es de código, el alcance sale
 * siempre de la cuenta autenticada y nunca de un `where` agregado después).
 *
 * - El titular de un proveedor gestiona a su proveedor y sus operadores.
 * - Un operador gestiona sus propios documentos.
 *
 * Los drones los resuelve `Flota` con el mismo criterio (dueño u operador). `puedeGestionar()` es, desde la F-A
 * del ADR 0100, el contrato {@see AlcanceDeSujetoProveedor} con el que `Verificacion` pregunta por un sujeto
 * `proveedor` u `operador` sin conocer este módulo.
 */
final class AlcanceDelSolicitante implements AlcanceDeSujetoProveedor
{
    public function proveedorDelTitular(int $usuarioId): ?Proveedor
    {
        return Proveedor::query()->where('usuario_titular_id', $usuarioId)->first();
    }

    /** El registro de operador vivo de la cuenta, si lo tiene (el operador de un proveedor, no su titular). */
    public function operadorDeLaCuenta(int $usuarioId): ?Operador
    {
        return Operador::query()->where('usuario_id', $usuarioId)->first();
    }

    public function puedeGestionar(int $usuarioId, string $sujetoTipo, int $sujetoId): bool
    {
        return match ($sujetoTipo) {
            'proveedor' => Proveedor::query()->whereKey($sujetoId)->where('usuario_titular_id', $usuarioId)->exists(),
            'operador' => $this->puedeGestionarOperador($usuarioId, $sujetoId),
            // El dron es de `Flota` y el cliente sube su verificación por su propia API (`Solicitudes`): ninguno de los dos es de este módulo.
            default => false,
        };
    }

    public function sujetoPropio(int $usuarioId): ?array
    {
        $operador = $this->operadorDeLaCuenta($usuarioId);

        if ($operador !== null) {
            return ['tipo' => 'operador', 'id' => $operador->id];
        }

        $proveedor = $this->proveedorDelTitular($usuarioId);

        return $proveedor === null ? null : ['tipo' => 'proveedor', 'id' => $proveedor->id];
    }

    public function operadorPropio(int $usuarioId): ?int
    {
        return $this->operadorDeLaCuenta($usuarioId)?->id;
    }

    public function operadorTitularDe(int $proveedorId): ?int
    {
        $proveedor = Proveedor::query()->find($proveedorId);

        if ($proveedor === null || $proveedor->usuario_titular_id === null) {
            return null;
        }

        // A lo sumo un operador puede tener este `usuario_id` (es el titular, una sola cuenta).
        return Operador::query()
            ->where('proveedor_id', $proveedorId)
            ->where('usuario_id', $proveedor->usuario_titular_id)
            ->value('id');
    }

    private function puedeGestionarOperador(int $usuarioId, int $operadorId): bool
    {
        $operador = Operador::query()->with('proveedor')->find($operadorId);

        return $operador !== null
            && ($operador->usuario_id === $usuarioId || $operador->proveedor->usuario_titular_id === $usuarioId);
    }
}
