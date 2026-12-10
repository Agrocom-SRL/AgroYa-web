<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Infraestructura\Eloquent\Bloqueo;

/**
 * Consulta de los bloqueos vigentes entre un cliente y un proveedor (ADR 0047, punto 18). Es el criterio de alcance
 * `SinBloqueo` del mapa, de los avisos de «Nueva solicitud», de ofertar y del chat: simétrico, así que da lo mismo quién bloqueó.
 */
final class Bloqueos
{
    public function vigenteEntre(int $clienteUsuarioId, ?int $proveedorId): ?Bloqueo
    {
        if ($proveedorId === null) {
            return null;
        }

        return Bloqueo::query()
            ->where('cliente_usuario_id', $clienteUsuarioId)
            ->where('proveedor_id', $proveedorId)
            ->where('vigente', 1)
            ->first();
    }

    public function hayEntre(int $clienteUsuarioId, ?int $proveedorId): bool
    {
        return $this->vigenteEntre($clienteUsuarioId, $proveedorId) !== null;
    }

    /**
     * Las cuentas de cliente con las que este proveedor tiene un bloqueo vigente.
     *
     * @return list<int>
     */
    public function clientesBloqueadosDelProveedor(int $proveedorId): array
    {
        return Bloqueo::query()->where('proveedor_id', $proveedorId)->where('vigente', 1)->pluck('cliente_usuario_id')
            ->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Los proveedores con los que esta cuenta de cliente tiene un bloqueo vigente.
     *
     * @return list<int>
     */
    public function proveedoresBloqueadosDelCliente(int $clienteUsuarioId): array
    {
        return Bloqueo::query()->where('cliente_usuario_id', $clienteUsuarioId)->where('vigente', 1)->pluck('proveedor_id')
            ->map(static fn (mixed $id): int => (int) $id)->all();
    }
}
