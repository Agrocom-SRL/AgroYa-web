<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\LecturaMapaDeSolicitudes;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use Illuminate\Support\Facades\DB;

/** Lectura del mapa general (ver {@see LecturaMapaDeSolicitudes}): una consulta por tipo, con join a terreno y cliente (sin N+1). */
final class LecturaMapaDeSolicitudesEloquent implements LecturaMapaDeSolicitudes
{
    /** {@inheritDoc} */
    public function solicitudes(int $limite): array
    {
        $filas = DB::table('sol_solicitudes_servicio as s')
            ->join('sol_terrenos as t', 't.id', '=', 's.terreno_id')
            ->join('sol_clientes as c', 'c.id', '=', 's.cliente_id')
            ->where('s.estado', '!=', EstadoSolicitud::Borrador->value)
            ->whereNull('s.deleted_at')
            ->whereNotNull('t.latitud')
            ->whereNotNull('t.longitud')
            ->selectRaw('s.id, s.estado, s.hectareas_solicitadas, s.cliente_id, s.cultivo, s.monto_final, s.monto_estimado, s.precio_ha_acordado, s.precio_ha_propuesto, s.tarifa_hectarea, s.fecha_limite, s.urgente')
            ->selectRaw('COALESCE(t.departamento_codigo, s.departamento_codigo) as departamento_codigo, COALESCE(t.provincia_codigo, s.provincia_codigo) as provincia_codigo, COALESCE(t.municipio, s.municipio) as municipio')
            ->addSelect(['t.nombre as terreno', 't.latitud', 't.longitud', 'c.razon_social as cliente'])
            ->orderByDesc('s.id')
            ->limit($limite + 1)
            ->get()
            ->all();

        return [
            'puntos' => array_map(
                static fn (object $fila): array => [
                    'id' => (int) $fila->id,
                    'estado' => (string) $fila->estado,
                    'hectareas' => (string) $fila->hectareas_solicitadas,
                    'cliente_id' => (int) $fila->cliente_id,
                    'cultivo' => self::texto($fila->cultivo),
                    'monto' => $fila->monto_final ?? $fila->monto_estimado,
                    'precio_ha' => $fila->precio_ha_acordado ?? $fila->precio_ha_propuesto ?? $fila->tarifa_hectarea,
                    'fecha_limite' => $fila->fecha_limite === null ? null : (string) $fila->fecha_limite,
                    'urgente' => (bool) $fila->urgente,
                    'departamento_codigo' => self::texto($fila->departamento_codigo),
                    'provincia_codigo' => self::texto($fila->provincia_codigo),
                    'municipio' => self::texto($fila->municipio),
                    'terreno' => (string) $fila->terreno,
                    'cliente' => (string) $fila->cliente,
                    'latitud' => (float) $fila->latitud,
                    'longitud' => (float) $fila->longitud,
                ],
                array_slice($filas, 0, $limite),
            ),
            'truncado' => count($filas) > $limite,
        ];
    }

    /** {@inheritDoc} */
    public function propiedades(int $limite): array
    {
        $filas = DB::table('sol_terrenos as t')
            ->join('sol_clientes as c', 'c.id', '=', 't.cliente_id')
            ->whereNull('t.deleted_at')
            ->whereNotNull('t.latitud')
            ->whereNotNull('t.longitud')
            ->select(['t.id', 't.nombre', 't.hectareas', 't.cultivo', 't.cliente_id', 't.municipio', 't.departamento_codigo', 't.provincia_codigo', 't.latitud', 't.longitud', 'c.razon_social as cliente'])
            ->selectSub(
                DB::table('sol_solicitudes_servicio as s')
                    ->selectRaw('count(*)')
                    ->whereColumn('s.terreno_id', 't.id')
                    ->where('s.estado', '!=', EstadoSolicitud::Borrador->value)
                    ->whereNull('s.deleted_at'),
                'solicitudes',
            )
            ->orderByDesc('t.id')
            ->limit($limite + 1)
            ->get()
            ->all();

        return [
            'puntos' => array_map(
                static fn (object $fila): array => [
                    'id' => (int) $fila->id,
                    'nombre' => (string) $fila->nombre,
                    'hectareas' => $fila->hectareas === null ? null : (string) $fila->hectareas,
                    'cultivo' => self::texto($fila->cultivo),
                    'cliente_id' => (int) $fila->cliente_id,
                    'cliente' => (string) $fila->cliente,
                    'municipio' => self::texto($fila->municipio),
                    'provincia_codigo' => self::texto($fila->provincia_codigo),
                    'departamento_codigo' => self::texto($fila->departamento_codigo),
                    'solicitudes' => (int) $fila->solicitudes,
                    'latitud' => (float) $fila->latitud,
                    'longitud' => (float) $fila->longitud,
                ],
                array_slice($filas, 0, $limite),
            ),
            'truncado' => count($filas) > $limite,
        ];
    }

    private static function texto(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }
}
