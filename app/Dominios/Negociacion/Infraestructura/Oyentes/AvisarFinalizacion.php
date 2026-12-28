<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizada;

/**
 * Cuando una de las partes marca «Trabajo terminado» (ADR 0102) avisa a la contraparte con el monto final, y a las dos si lo
 * finalizó un administrador (ADR 0104);
 * la pantalla se sincroniza en vivo para las dos.
 */
final class AvisarFinalizacion
{
    public function __construct(
        private readonly Avisador $avisos,
        private readonly LecturaProveedores $proveedores,
    ) {}

    public function handle(SolicitudFinalizada $evento): void
    {
        $cliente = [$evento->clienteUsuarioId];
        $proveedor = $evento->proveedorId === null ? [] : $this->proveedores->usuariosDeAviso($evento->proveedorId);

        $this->avisos->avisar(
            'solicitud_finalizada',
            "solicitud_finalizada:{$evento->solicitudId}",
            ['solicitud' => $evento->solicitudId, 'monto' => $evento->montoFinal, 'finalizada_por' => $evento->finalizadaPor],
            $evento->solicitudId,
            match ($evento->finalizadaPor) {
                'cliente' => $proveedor,
                'administrador' => [...$cliente, ...$proveedor],
                default => $cliente,
            },
            [...$proveedor, ...$cliente],
        );
    }
}
