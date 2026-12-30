<?php

namespace App\Dominios\Metricas\Infraestructura\Lectura;

use App\Dominios\Metricas\Contratos\LecturaActividadDeOperadores;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/** Actividad por operador leída de `vw_metricas_avisos_operador`, `_ofertas_operador` y `_solicitudes`. */
final class LecturaActividadDeOperadoresVistas implements LecturaActividadDeOperadores
{
    public function avisos(DateTimeInterface $desde, DateTimeInterface $hasta): array
    {
        return $this->contar('vw_metricas_avisos_operador', 'avisado_en', $desde, $hasta);
    }

    public function ofertas(DateTimeInterface $desde, DateTimeInterface $hasta): array
    {
        return $this->contar('vw_metricas_ofertas_operador', 'ofrecida_en', $desde, $hasta);
    }

    public function adjudicados(DateTimeInterface $desde, DateTimeInterface $hasta): array
    {
        // Se suma en diezmilésimas enteras: la suma es exacta en MariaDB (DECIMAL) y en la SQLite de las pruebas (sin decimales).
        $filas = DB::table('vw_metricas_solicitudes')
            ->whereNotNull('proveedor_id')
            ->whereBetween('adjudicada_en', [$desde, $hasta])
            ->groupBy('proveedor_id')
            ->selectRaw('proveedor_id, COUNT(*) AS trabajos, SUM(ROUND(hectareas_solicitadas * 10000)) AS diezmilesimas')
            ->get();

        $actividad = [];

        foreach ($filas as $fila) {
            $actividad[(int) $fila->proveedor_id] = [
                'trabajos' => (int) $fila->trabajos,
                'hectareas' => bcdiv(number_format((float) $fila->diezmilesimas, 0, '', ''), '10000', 4),
            ];
        }

        return $actividad;
    }

    /** @return array<int, int> */
    private function contar(string $vista, string $fecha, DateTimeInterface $desde, DateTimeInterface $hasta): array
    {
        return DB::table($vista)
            ->whereBetween($fecha, [$desde, $hasta])
            ->groupBy('proveedor_id')
            ->selectRaw('proveedor_id, COUNT(*) AS total')
            ->pluck('total', 'proveedor_id')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }
}
