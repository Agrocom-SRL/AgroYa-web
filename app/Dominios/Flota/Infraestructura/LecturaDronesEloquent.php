<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Aplicacion\FotosObligatorias;
use App\Dominios\Flota\Contratos\DatosDron;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Lectura de drones para otros módulos (ver {@see LecturaDrones}). */
final class LecturaDronesEloquent implements LecturaDrones
{
    public function dron(int $id): ?DatosDron
    {
        $dron = Dron::query()->find($id);

        return $dron === null ? null : new DatosDron(
            $dron->id,
            $dron->dueno_proveedor_id,
            $dron->operador_proveedor_id,
            $dron->marca,
            $dron->modelo,
            $dron->estado->value,
            (string) $dron->capacidad_tanque_l,
        );
    }

    public function tieneDron(int $proveedorId): bool
    {
        return $this->dronesVivosDe($proveedorId)->exists();
    }

    public function tieneDronConFotosSubidas(int $proveedorId): bool
    {
        // Con `ONLY_FULL_GROUP_BY` (modo estricto) solo se puede seleccionar la columna agrupada.
        return DB::table('flo_dron_fotos')
            ->select('dron_id')
            ->whereIn('dron_id', $this->dronesVivosDe($proveedorId)->select('id'))
            ->whereIn('estado', ['en_revision', 'aprobada'])
            ->whereNull('deleted_at')
            ->groupBy('dron_id')
            ->havingRaw('count(*) >= ?', [FotosObligatorias::MINIMO])
            ->exists();
    }

    public function tieneDronAprobado(int $proveedorId): bool
    {
        return $this->dronesVivosDe($proveedorId)->where('estado', EstadoAprobacion::Aprobado->value)->exists();
    }

    /** @return Builder<Dron> */
    private function dronesVivosDe(int $proveedorId): Builder
    {
        return Dron::query()
            ->where(fn (Builder $consulta) => $consulta->where('dueno_proveedor_id', $proveedorId)->orWhere('operador_proveedor_id', $proveedorId))
            ->where('estado', '!=', EstadoAprobacion::Baja->value);
    }

    public function fotosAprobadas(int $dronId): array
    {
        return DB::table('flo_dron_fotos')
            ->where('dron_id', $dronId)
            ->where('estado', 'aprobada')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): array => ['id' => (int) $id])
            ->all();
    }
}
