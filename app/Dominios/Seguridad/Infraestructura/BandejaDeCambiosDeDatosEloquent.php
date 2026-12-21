<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Seguridad\Aplicacion\ColaDeSolicitudesDeCambioDeDatos;
use App\Dominios\Seguridad\Aplicacion\ResolverSolicitudDeCambioDeDatos;
use App\Dominios\Seguridad\Contratos\BandejaDeCambiosDeDatos;
use App\Dominios\Seguridad\Contratos\CambioDeDatosNoResuelto;
use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Implementa {@see BandejaDeCambiosDeDatos} con la cola y la resolución de Seguridad, sin cambiar su lógica. */
final class BandejaDeCambiosDeDatosEloquent implements BandejaDeCambiosDeDatos
{
    public function __construct(
        private readonly ColaDeSolicitudesDeCambioDeDatos $cola,
        private readonly ResolverSolicitudDeCambioDeDatos $resolver,
    ) {}

    public function estados(): array
    {
        return array_map(static fn (EstadoDeSolicitudDeCambio $estado): string => $estado->value, EstadoDeSolicitudDeCambio::cases());
    }

    /** @return LengthAwarePaginator<int, covariant object> */
    public function listar(?string $estado, ?string $busqueda): LengthAwarePaginator
    {
        return $this->cola->listar($estado === null ? null : EstadoDeSolicitudDeCambio::tryFrom($estado), $busqueda);
    }

    public function solicitud(int $id): ?object
    {
        return $this->cola->solicitud($id);
    }

    public function aprobar(int $solicitudId, int $adminId): void
    {
        try {
            $this->resolver->aprobar($solicitudId, $adminId);
        } catch (CambioDeDatosRechazado $excepcion) {
            throw new CambioDeDatosNoResuelto($excepcion->estadoHttp, $excepcion->getMessage());
        }
    }

    public function rechazar(int $solicitudId, int $adminId, string $motivo): void
    {
        try {
            $this->resolver->rechazar($solicitudId, $adminId, $motivo);
        } catch (CambioDeDatosRechazado $excepcion) {
            throw new CambioDeDatosNoResuelto($excepcion->estadoHttp, $excepcion->getMessage());
        }
    }
}
