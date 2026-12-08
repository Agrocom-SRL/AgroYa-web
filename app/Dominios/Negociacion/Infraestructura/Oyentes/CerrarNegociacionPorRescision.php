<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Negociacion\Aplicacion\MaquinaEstados\MaquinaEstadosOferta;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use Illuminate\Support\Facades\DB;

/**
 * Al rescindirse un servicio (ADR 0052) cierra la oferta adjudicada y las vigentes y avisa a la
 * contraparte de quien rescindió. La penalización de quien rescinde ya quedó registrada en la misma transacción que la rescisión.
 */
final class CerrarNegociacionPorRescision
{
    public function __construct(
        private readonly MaquinaEstadosOferta $estados,
        private readonly Avisador $avisos,
        private readonly LecturaProveedores $proveedores,
    ) {}

    public function handle(SolicitudRescindida $evento): void
    {
        DB::transaction(function () use ($evento): void {
            Oferta::query()
                ->where('solicitud_id', $evento->solicitudId)
                ->whereIn('estado', [EstadoOferta::Aceptada->value, EstadoOferta::Vigente->value])
                ->lockForUpdate()
                ->get()
                ->each(fn (Oferta $oferta) => $this->estados->transicionar($oferta, EstadoOferta::Cerrada));
        });

        // El mutuo acuerdo (ADR 0058) ya avisó a quien lo propuso; aquí solo se cierra la negociación.
        if ($evento->rescindidaPor === 'mutuo') {
            return;
        }

        $contraparte = $evento->rescindidaPor === 'cliente'
            ? ($evento->proveedorId === null ? [] : $this->proveedores->usuariosDeAviso($evento->proveedorId))
            : [$evento->clienteUsuarioId];

        $this->avisos->avisar('solicitud_rescindida', "solicitud_rescindida:{$evento->solicitudId}", ['solicitud' => $evento->solicitudId, 'motivo' => $evento->motivo], $evento->solicitudId, $contraparte);
    }
}
