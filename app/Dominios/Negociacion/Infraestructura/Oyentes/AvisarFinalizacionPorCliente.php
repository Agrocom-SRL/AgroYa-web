<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizadaPorCliente;
use Illuminate\Support\Facades\DB;

/**
 * Cuando el cliente finaliza el servicio (ADR 0052) elimina la última ubicación del piloto y avisa a
 * las dos partes con el monto a pagar, igual que cuando el cierre del piloto lo finaliza.
 */
final class AvisarFinalizacionPorCliente
{
    public function __construct(
        private readonly Avisador $avisos,
        private readonly LecturaProveedores $proveedores,
    ) {}

    public function handle(SolicitudFinalizadaPorCliente $evento): void
    {
        DB::table('neg_ubicaciones')->where('solicitud_id', $evento->solicitudId)->delete();

        $proveedor = $evento->proveedorId === null ? [] : $this->proveedores->usuariosDeAviso($evento->proveedorId);

        $this->avisos->avisar('solicitud_finalizada', "solicitud_finalizada:{$evento->solicitudId}", ['solicitud' => $evento->solicitudId, 'monto' => $evento->montoFinal], $evento->solicitudId, [$evento->clienteUsuarioId, ...$proveedor]);
    }
}
