<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\CierreDeServicios;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** @see CierreDeServicios */
final class CierreDeServiciosEloquent implements CierreDeServicios
{
    private const array CERRADOS = [EstadoSolicitud::Finalizada, EstadoSolicitud::Calificada, EstadoSolicitud::Cancelada];

    public function cerradosEn(array $solicitudIds): array
    {
        if ($solicitudIds === []) {
            return [];
        }

        $ultimoCambio = DB::table('sol_solicitud_cambios_estado')
            ->whereIn('solicitud_id', $solicitudIds)
            ->groupBy('solicitud_id')
            ->selectRaw('solicitud_id, MAX(created_at) AS momento')
            ->pluck('momento', 'solicitud_id');

        $cierres = [];

        $filas = DB::table('sol_solicitudes_servicio')
            ->whereIn('id', $solicitudIds)
            ->whereIn('estado', array_map(static fn (EstadoSolicitud $estado): string => $estado->value, self::CERRADOS))
            ->get(['id', 'finalizada_en', 'rescindida_en', 'updated_at']);

        foreach ($filas as $fila) {
            $fechas = array_filter([$ultimoCambio[$fila->id] ?? null, $fila->finalizada_en, $fila->rescindida_en]);

            // Sin historial ni fechas propias (datos anteriores al historial) cuenta la última modificación de la fila.
            if ($fechas === []) {
                $fechas = [$fila->updated_at];
            }

            $cierres[(int) $fila->id] = max(array_map(static fn (string $fecha): CarbonImmutable => CarbonImmutable::parse($fecha), $fechas));
        }

        return $cierres;
    }
}
