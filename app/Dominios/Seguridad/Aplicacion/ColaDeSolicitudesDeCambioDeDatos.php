<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecSolicitudCambioDatos;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lectura de la cola del panel de las solicitudes de cambio de datos personales (ADR 0088, segundo paso): las pendientes
 * primero y la más vieja antes, con filtro por estado y búsqueda por el nombre de la cuenta. Resolver lo hace
 * {@see ResolverSolicitudDeCambioDeDatos}; esta clase solo lee.
 */
final class ColaDeSolicitudesDeCambioDeDatos
{
    private const POR_PAGINA = 20;

    /** @return LengthAwarePaginator<int, SecSolicitudCambioDatos> */
    public function listar(?EstadoDeSolicitudDeCambio $estado, ?string $busqueda): LengthAwarePaginator
    {
        return SecSolicitudCambioDatos::query()
            ->with('usuario')
            ->when($estado !== null, fn (Builder $consulta) => $consulta->where('estado', $estado?->value))
            ->when($busqueda !== null, fn (Builder $consulta) => $consulta->whereHas(
                'usuario',
                fn (Builder $cuenta) => $cuenta->where('name', 'like', '%'.addcslashes((string) $busqueda, '%_\\').'%'),
            ))
            ->orderByRaw('CASE WHEN estado = ? THEN 0 ELSE 1 END', [EstadoDeSolicitudDeCambio::Pendiente->value])
            ->orderByRaw('CASE WHEN estado = ? THEN id ELSE -id END', [EstadoDeSolicitudDeCambio::Pendiente->value])
            ->paginate(self::POR_PAGINA)
            ->withQueryString();
    }

    public function solicitud(int $id): ?SecSolicitudCambioDatos
    {
        return SecSolicitudCambioDatos::query()->with('usuario')->find($id);
    }

    public function pendientes(): int
    {
        return SecSolicitudCambioDatos::query()->where('estado', EstadoDeSolicitudDeCambio::Pendiente->value)->count();
    }
}
