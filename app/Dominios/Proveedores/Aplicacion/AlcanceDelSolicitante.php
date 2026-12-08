<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Dominio\TipoSujeto;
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
 * Los drones los resuelve `Flota` con el mismo criterio (dueño u operador).
 */
final class AlcanceDelSolicitante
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

    public function puedeGestionar(int $usuarioId, TipoSujeto $tipo, int $sujetoId): bool
    {
        return match ($tipo) {
            TipoSujeto::Proveedor => Proveedor::query()->whereKey($sujetoId)->where('usuario_titular_id', $usuarioId)->exists(),
            TipoSujeto::Operador => $this->puedeGestionarOperador($usuarioId, $sujetoId),
            // El cliente sube su verificación por su propia API (`Solicitudes`), nunca por los documentos del proveedor.
            TipoSujeto::Dron, TipoSujeto::Cliente => false,
        };
    }

    private function puedeGestionarOperador(int $usuarioId, int $operadorId): bool
    {
        $operador = Operador::query()->with('proveedor')->find($operadorId);

        return $operador !== null
            && ($operador->usuario_id === $usuarioId || $operador->proveedor->usuario_titular_id === $usuarioId);
    }
}
