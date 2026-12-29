<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Reclamos\Contratos\ReclamosDelServicio;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\HistorialSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;

/**
 * Hasta cuándo la otra parte ve los contactos de referencia de un trabajo (ADR 0109): mientras está en marcha y un plazo
 * después de terminarlo o rescindirlo. Con un reclamo abierto siguen visibles y el plazo corre desde que se resuelve.
 * Sin fecha de cierre conocida se ocultan. Consulta en bloque: no crece con la cantidad de trabajos.
 */
final class VisibilidadDeContactosDeReferencia
{
    public function __construct(private readonly ReclamosDelServicio $reclamos) {}

    /**
     * @param  iterable<SolicitudServicio>  $solicitudes  adjudicadas.
     * @return list<int> las que ya no los muestran.
     */
    public function vencidas(iterable $solicitudes): array
    {
        $cierres = [];
        $sinFecha = [];

        foreach ($solicitudes as $solicitud) {
            if (in_array($solicitud->estado, [EstadoSolicitud::Adjudicada, EstadoSolicitud::EnEjecucion], true)) {
                continue;
            }

            $fecha = $solicitud->finalizada_en ?? $solicitud->rescindida_en;
            $cierres[$solicitud->id] = $fecha;

            if ($fecha === null) {
                $sinFecha[] = $solicitud->id;
            }
        }

        // Datos viejos sin la columna: la fecha en que el historial anota que terminó o se canceló.
        if ($sinFecha !== []) {
            $pasos = HistorialSolicitud::query()
                ->whereIn('solicitud_id', $sinFecha)
                ->whereIn('estado_nuevo', [EstadoSolicitud::Finalizada->value, EstadoSolicitud::Cancelada->value])
                ->orderBy('id')
                ->get(['id', 'solicitud_id', 'created_at']);

            foreach ($pasos as $paso) {
                $cierres[(int) $paso->solicitud_id] = $paso->created_at;
            }
        }

        $limite = Carbon::now()->subDays((int) config('solicitudes.contactos_de_referencia.visibles_dias'));
        $vencidas = array_keys(array_filter($cierres, static fn (?Carbon $fecha): bool => $fecha === null || $fecha->lessThan($limite)));

        if ($vencidas === []) {
            return [];
        }

        $abiertos = $this->reclamos->conReclamoAbierto($vencidas);
        $resueltos = $this->reclamos->resueltosEn($vencidas);

        return array_values(array_filter($vencidas, static fn (int $id): bool => ! in_array($id, $abiertos, true)
            && (! isset($resueltos[$id]) || Carbon::instance($resueltos[$id])->lessThan($limite))));
    }
}
