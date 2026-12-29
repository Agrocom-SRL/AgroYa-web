<?php

namespace App\Dominios\Reclamos\Infraestructura;

use App\Dominios\Reclamos\Aplicacion\ParametrosDeReclamo;
use App\Dominios\Reclamos\Contratos\ReclamosDelServicio;
use App\Dominios\Reclamos\Dominio\EstadoReclamo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** @see ReclamosDelServicio */
final class ReclamosDelServicioEloquent implements ReclamosDelServicio
{
    public function __construct(private readonly ParametrosDeReclamo $parametros) {}

    public function abiertoDe(int $solicitudId): ?int
    {
        $id = DB::table('rcl_reclamos')
            ->where('solicitud_id', $solicitudId)
            ->whereNull('deleted_at')
            ->whereIn('estado', self::abiertos())
            ->orderByDesc('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function conReclamoAbierto(array $solicitudIds): array
    {
        if ($solicitudIds === []) {
            return [];
        }

        return DB::table('rcl_reclamos')
            ->whereIn('solicitud_id', $solicitudIds)
            ->whereNull('deleted_at')
            ->whereIn('estado', self::abiertos())
            ->distinct()
            ->pluck('solicitud_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function terminadosEn(array $solicitudIds): array
    {
        if ($solicitudIds === []) {
            return [];
        }

        $terminados = [];

        $filas = DB::table('rcl_reclamos')
            ->whereIn('solicitud_id', $solicitudIds)
            ->whereNotIn('estado', self::abiertos())
            ->get(['solicitud_id', 'updated_at', 'apelable_hasta']);

        foreach ($filas as $fila) {
            $fin = max(array_map(static fn (string $fecha): CarbonImmutable => CarbonImmutable::parse($fecha), array_filter([$fila->updated_at, $fila->apelable_hasta])));
            $id = (int) $fila->solicitud_id;

            if (! isset($terminados[$id]) || $fin > $terminados[$id]) {
                $terminados[$id] = $fin;
            }
        }

        return $terminados;
    }

    public function resueltosEn(array $solicitudIds): array
    {
        if ($solicitudIds === []) {
            return [];
        }

        return DB::table('rcl_reclamos')
            ->whereIn('solicitud_id', $solicitudIds)
            ->whereNull('deleted_at')
            ->whereNotIn('estado', self::abiertos())
            ->groupBy('solicitud_id')
            ->selectRaw('solicitud_id, max(updated_at) as resuelto_en')
            ->get()
            ->mapWithKeys(static fn (object $fila): array => [(int) $fila->solicitud_id => CarbonImmutable::parse($fila->resuelto_en)])
            ->all();
    }

    public function plazoDeAperturaDias(): int
    {
        return max($this->parametros->aperturaProveedorDias(), (int) ceil($this->parametros->aperturaClienteHoras() / 24));
    }

    public function conTextoSinPurgar(): array
    {
        $borrado = self::textoPurgado();

        return DB::table('rcl_reclamos')
            ->where(static function ($consulta) use ($borrado): void {
                $consulta->where('detalle', '!=', $borrado)
                    ->orWhereExists(static function ($mensajes) use ($borrado): void {
                        $mensajes->select(DB::raw(1))->from('rcl_mensajes')
                            ->whereColumn('rcl_mensajes.reclamo_id', 'rcl_reclamos.id')
                            ->where('rcl_mensajes.texto', '!=', $borrado);
                    });
            })
            ->distinct()
            ->pluck('solicitud_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function purgarTexto(int $solicitudId): int
    {
        $borrado = self::textoPurgado();
        $reclamos = DB::table('rcl_reclamos')->where('solicitud_id', $solicitudId)->pluck('id')->all();

        if ($reclamos === []) {
            return 0;
        }

        // Por consulta directa y sin tocar `updated_at`: la fecha de cierre del reclamo sigue siendo la real.
        return DB::table('rcl_reclamos')->whereIn('id', $reclamos)->where('detalle', '!=', $borrado)->update(['detalle' => $borrado])
            + DB::table('rcl_mensajes')->whereIn('reclamo_id', $reclamos)->where('texto', '!=', $borrado)->update(['texto' => $borrado]);
    }

    /** @return list<string> */
    private static function abiertos(): array
    {
        return array_values(array_map(static fn (EstadoReclamo $estado): string => $estado->value, array_filter(EstadoReclamo::cases(), static fn (EstadoReclamo $estado): bool => $estado->estaViva())));
    }

    private static function textoPurgado(): string
    {
        return (string) __('reclamos.retencion.texto_purgado');
    }
}
