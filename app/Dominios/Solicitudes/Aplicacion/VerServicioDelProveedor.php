<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\LecturaServiciosDelProveedor;
use App\Dominios\Solicitudes\Contratos\ServicioDelProveedor;

/**
 * `GET /api/proveedores/mi/servicios/{id}`: un servicio de la cuenta por id de solicitud. El alcance sale
 * de la cuenta del token, nunca de un parámetro, y es el mismo de {@see ListarServiciosDelProveedor}.
 * Un id ajeno o inexistente devuelve `null` (invariante 5 de CLAUDE.md).
 */
final class VerServicioDelProveedor
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly LecturaEquipos $equipos,
        private readonly LecturaServiciosDelProveedor $servicios,
    ) {}

    public function ejecutar(int $usuarioId, int $solicitudId): ?ServicioDelProveedor
    {
        return $this->servicios->porId(
            $solicitudId,
            $this->proveedores->proveedorDelTitular($usuarioId)?->id,
            // También los equipos ya cerrados: cambiar de dron no le quita el trabajo a quien lo ejecuta (ADR 0105).
            $this->equipos->equiposDeCuenta($usuarioId, soloVigentes: false),
        );
    }
}
