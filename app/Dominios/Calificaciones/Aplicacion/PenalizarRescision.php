<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Registra la penalización de quien rescinde (ADR 0052) y recalcula su promedio: la
 * penalización cuenta como una calificación de 1 estrella para la parte que rescindió.
 * Es única por solicitud y parte, así que repetirla (un reintento, dos pedidos a la vez)
 * deja el mismo resultado. Se llama dentro de la transacción de la rescisión.
 */
final class PenalizarRescision implements PenalizacionesPorRescision
{
    public function __construct(private readonly RecalcularReputacion $reputacion) {}

    public function penalizar(int $solicitudId, string $parte, int $clienteId, ?int $proveedorId, int $autorUsuarioId, string $motivo): bool
    {
        $ya = Penalizacion::query()->where('solicitud_id', $solicitudId)->where('parte', $parte)->exists();

        if ($ya) {
            return false;
        }

        try {
            DB::transaction(fn () => Penalizacion::query()->create([
                'solicitud_id' => $solicitudId,
                'parte' => $parte,
                'cliente_id' => $clienteId,
                'proveedor_id' => $proveedorId,
                'autor_usuario_id' => $autorUsuarioId,
                'tipo' => 'rescision',
                'motivo' => $motivo,
            ]));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        if ($parte === self::PROVEEDOR && $proveedorId !== null) {
            $this->reputacion->deProveedor($proveedorId);
        } elseif ($parte === self::CLIENTE) {
            $this->reputacion->deCliente($clienteId);
        }

        return true;
    }

    public function rescisionesDelProveedor(int $proveedorId): int
    {
        return Penalizacion::query()->where('proveedor_id', $proveedorId)->where('parte', self::PROVEEDOR)->count();
    }

    public function solicitudesRescindidasPorProveedor(int $proveedorId, \DateTimeInterface $desde): array
    {
        return Penalizacion::query()->where('proveedor_id', $proveedorId)->where('parte', self::PROVEEDOR)->where('created_at', '>=', $desde)
            ->pluck('solicitud_id')->map(fn ($id): int => (int) $id)->all();
    }

    public function rescisionesDelCliente(int $clienteId): int
    {
        return Penalizacion::query()->where('cliente_id', $clienteId)->where('parte', self::CLIENTE)->count();
    }
}
