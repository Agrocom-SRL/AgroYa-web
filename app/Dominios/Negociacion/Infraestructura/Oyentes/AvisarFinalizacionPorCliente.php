<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizadaPorCliente;

/**
 * Cuando el cliente finaliza el servicio (ADR 0052) avisa a las dos partes con el monto a pagar.
 */
final class AvisarFinalizacionPorCliente
{
    public function __construct(
        private readonly Avisador $avisos,
        private readonly LecturaProveedores $proveedores,
    ) {}

    public function handle(SolicitudFinalizadaPorCliente $evento): void
    {
        $proveedor = $evento->proveedorId === null ? [] : $this->proveedores->usuariosDeAviso($evento->proveedorId);

        $this->avisos->avisar('solicitud_finalizada', "solicitud_finalizada:{$evento->solicitudId}", ['solicitud' => $evento->solicitudId, 'monto' => $evento->montoFinal], $evento->solicitudId, [$evento->clienteUsuarioId, ...$proveedor]);
    }
}
