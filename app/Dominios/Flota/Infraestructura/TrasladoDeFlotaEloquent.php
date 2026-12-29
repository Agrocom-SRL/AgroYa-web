<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Flota\Contratos\TrasladoDeFlota;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class TrasladoDeFlotaEloquent implements TrasladoDeFlota
{
    public function equiposDelOperador(int $operadorId): array
    {
        return array_values(array_map('intval', Equipo::query()->where('operador_id', $operadorId)->pluck('id')->all()));
    }

    public function dronesDe(int $operadorId, int $usuarioId, int $proveedorId): array
    {
        return Dron::query()
            ->where('dueno_proveedor_id', $proveedorId)
            ->where(fn (Builder $suyos) => $suyos
                ->where('created_by', $usuarioId)
                ->orWhereIn('id', $this->abiertos()->where('operador_id', $operadorId)->select('dron_id')))
            ->whereNotIn('id', $this->abiertos()->where('operador_id', '!=', $operadorId)->select('dron_id'))
            ->orderBy('id')
            ->get()
            ->mapWithKeys(static fn (Dron $dron): array => [$dron->id => trim("{$dron->marca} {$dron->modelo}")])
            ->all();
    }

    public function trasladar(int $operadorId, int $usuarioId, int $origenId, int $destinoId): void
    {
        $dronIds = array_keys($this->dronesDe($operadorId, $usuarioId, $origenId));

        foreach (Dron::query()->whereKey($dronIds)->lockForUpdate()->get() as $dron) {
            $dron->dueno_proveedor_id = $destinoId;

            if ($dron->operador_proveedor_id === $origenId) {
                $dron->operador_proveedor_id = $destinoId;
            }

            $dron->save();
        }

        $hoy = Carbon::today();

        foreach ($this->abiertos()->where('operador_id', $operadorId)->where('proveedor_id', $origenId)->lockForUpdate()->get() as $equipo) {
            // El que empezó hoy o después no tiene historia que conservar: cambia de proveedor en el lugar.
            if ($equipo->vigente_desde->gte($hoy)) {
                $equipo->proveedor_id = $destinoId;
                $equipo->save();

                continue;
            }

            $hasta = $equipo->vigente_hasta;
            $equipo->vigente_hasta = $hoy->copy()->subDay();
            $equipo->save();

            // Los auxiliares son del proveedor de origen y no viajan.
            Equipo::query()->create([
                'proveedor_id' => $destinoId,
                'operador_id' => $operadorId,
                'dron_id' => $equipo->dron_id,
                'vigente_desde' => $hoy,
                'vigente_hasta' => $hasta,
            ]);
        }
    }

    /**
     * Los equipos vigentes o por empezar.
     *
     * @return Builder<Equipo>
     */
    private function abiertos(): Builder
    {
        return Equipo::query()
            ->where(static fn (Builder $vigencia) => $vigencia->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', Carbon::today()));
    }
}
