<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\LecturaServiciosDelProveedor;
use App\Dominios\Solicitudes\Contratos\ServicioDelProveedor;

/**
 * `GET /api/proveedores/mi/servicios` (ADR 0052): los servicios que lleva la cuenta del proveedor.
 * El alcance sale de la cuenta del token, nunca de un parámetro: los servicios adjudicados al
 * proveedor del que es titular y los de los equipos de flota en los que es o fue operador.
 * Un id ajeno no existe para ella (invariante 5 de CLAUDE.md); una cuenta sin proveedor ni equipo
 * recibe la lista vacía.
 */
final class ListarServiciosDelProveedor
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly LecturaEquipos $equipos,
        private readonly LecturaServiciosDelProveedor $servicios,
    ) {}

    /** @return list<ServicioDelProveedor> */
    public function ejecutar(int $usuarioId): array
    {
        return $this->servicios->delProveedor(
            $this->proveedores->proveedorDelTitular($usuarioId)?->id,
            // También los equipos ya cerrados: cambiar de dron no le quita el trabajo a quien lo ejecuta (ADR 0105).
            $this->equipos->equiposDeCuenta($usuarioId, soloVigentes: false),
        );
    }
}
