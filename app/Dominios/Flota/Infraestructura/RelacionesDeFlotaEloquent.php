<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Flota\Contratos\DatosEquipoDeRelacion;
use App\Dominios\Flota\Contratos\RelacionesDeFlota;
use Illuminate\Support\Facades\DB;

/** Tres consultas como mucho, sin importar cuántos equipos se pidan. */
final class RelacionesDeFlotaEloquent implements RelacionesDeFlota
{
    public function equipos(array $equipoIds): array
    {
        return $equipoIds === [] ? [] : $this->leer('id', $equipoIds);
    }

    public function miniaturas(array $dronIds): array
    {
        return $dronIds === [] ? [] : DB::table('flo_dron_fotos')
            ->whereIn('dron_id', $dronIds)
            ->whereNull('deleted_at')
            ->where('estado', '!=', 'rechazada')
            ->orderByDesc('id')
            ->pluck('id', 'dron_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function delOperador(int $operadorId): array
    {
        return $this->leer('operador_id', [$operadorId]);
    }

    public function delDron(int $dronId): array
    {
        return $this->leer('dron_id', [$dronId]);
    }

    /**
     * @param  list<int>  $valores
     * @return array<int, DatosEquipoDeRelacion>
     */
    private function leer(string $columna, array $valores): array
    {
        $equipos = DB::table('flo_equipos')->whereIn($columna, $valores)->orderByDesc('id')->get(['id', 'operador_id', 'dron_id']);

        if ($equipos->isEmpty()) {
            return [];
        }

        $dronIds = $equipos->pluck('dron_id')->unique()->values()->all();
        $drones = DB::table('flo_drones')->whereIn('id', $dronIds)->get(['id', 'marca', 'modelo', 'estado', 'capacidad_tanque_l'])->keyBy('id');
        $fotos = DB::table('flo_dron_fotos')
            ->whereIn('dron_id', $dronIds)
            ->whereNull('deleted_at')
            ->where('estado', '!=', 'rechazada')
            ->orderBy('id')
            ->get(['id', 'dron_id'])
            ->groupBy('dron_id');
        $relaciones = [];

        foreach ($equipos as $equipo) {
            $dron = $drones->get($equipo->dron_id);

            if ($dron === null) {
                continue;
            }

            $relaciones[(int) $equipo->id] = new DatosEquipoDeRelacion(
                (int) $equipo->id,
                (int) $equipo->operador_id,
                (int) $dron->id,
                trim("{$dron->marca} {$dron->modelo}"),
                (string) $dron->estado,
                (string) $dron->capacidad_tanque_l,
                isset($fotos[$dron->id]) ? array_values($fotos[$dron->id]->map(static fn (object $foto): int => (int) $foto->id)->all()) : [],
            );
        }

        return $relaciones;
    }
}
