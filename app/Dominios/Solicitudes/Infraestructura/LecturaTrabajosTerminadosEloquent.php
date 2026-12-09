<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\LecturaTrabajosTerminados;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;

final class LecturaTrabajosTerminadosEloquent implements LecturaTrabajosTerminados
{
    public function fechasDeCierre(string $parte, int $id, int $limite): array
    {
        return SolicitudServicio::query()
            ->where($parte === 'cliente' ? 'cliente_id' : 'proveedor_id', $id)
            ->whereNotNull('finalizada_en')
            ->whereIn('estado', ['finalizada', 'calificada', 'en_reclamo'])
            ->orderByDesc('finalizada_en')
            ->limit($limite)
            ->pluck('finalizada_en')
            ->map(fn ($fecha): string => Carbon::parse($fecha)->toIso8601String())
            ->all();
    }
}
