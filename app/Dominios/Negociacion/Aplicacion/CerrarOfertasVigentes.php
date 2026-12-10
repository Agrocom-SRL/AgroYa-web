<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Aplicacion\MaquinaEstados\MaquinaEstadosOferta;
use App\Dominios\Negociacion\Contratos\CerrarOfertasPorCambioDeSolicitud;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;

/** @see CerrarOfertasPorCambioDeSolicitud */
final class CerrarOfertasVigentes implements CerrarOfertasPorCambioDeSolicitud
{
    public function __construct(
        private readonly MaquinaEstadosOferta $estados,
        private readonly Negociar $negociar,
    ) {}

    public function cerrar(int $solicitudId, string $motivo): array
    {
        $vigentes = Oferta::query()
            ->where('solicitud_id', $solicitudId)
            ->where('estado', EstadoOferta::Vigente->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $vigentes->each(fn (Oferta $oferta) => $this->estados->transicionar($oferta, EstadoOferta::Cerrada, $motivo));

        if ($vigentes->isNotEmpty()) {
            $this->negociar->reabrirSiNoQuedan($solicitudId);
        }

        return $vigentes->pluck('proveedor_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }
}
