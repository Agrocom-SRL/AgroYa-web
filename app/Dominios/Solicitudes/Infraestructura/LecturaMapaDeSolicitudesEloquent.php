<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\FiltroDelMapa;
use App\Dominios\Solicitudes\Contratos\LecturaMapaDeSolicitudes;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\GrupoDelMapa;
use App\Dominios\Solicitudes\Dominio\NombreDeMunicipio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Database\Query\Builder;

/** Lectura del mapa del panel (ver {@see LecturaMapaDeSolicitudes}): una consulta con join a terreno y cliente. */
final class LecturaMapaDeSolicitudesEloquent implements LecturaMapaDeSolicitudes
{
    private const DEPARTAMENTO = 'COALESCE(t.departamento_codigo, s.departamento_codigo)';

    private const PROVINCIA = 'COALESCE(t.provincia_codigo, s.provincia_codigo)';

    private const MUNICIPIO = 'COALESCE(t.municipio, s.municipio)';

    /** {@inheritDoc} */
    public function puntos(FiltroDelMapa $filtro, int $limite): array
    {
        $consulta = $this->base()
            ->whereNotNull('t.latitud')
            ->whereNotNull('t.longitud')
            ->selectRaw('s.id, s.estado, s.hectareas_solicitadas, COALESCE(s.publicada_en, s.created_at) as fecha')
            ->selectRaw(self::DEPARTAMENTO.' as departamento_codigo, '.self::PROVINCIA.' as provincia_codigo, '.self::MUNICIPIO.' as municipio')
            ->addSelect(['t.nombre as terreno', 't.latitud', 't.longitud', 'c.razon_social as cliente'])
            ->orderByDesc('s.id')
            ->limit($limite + 1);

        $estados = array_map(
            static fn (EstadoSolicitud $estado): string => $estado->value,
            array_merge(...array_map(static fn (GrupoDelMapa $grupo): array => $grupo->estados(), $filtro->grupos)),
        );
        $consulta->whereIn('s.estado', $estados);

        if ($filtro->departamentoCodigo !== null) {
            $consulta->whereRaw(self::DEPARTAMENTO.' = ?', [$filtro->departamentoCodigo]);
        }

        if ($filtro->provinciaCodigo !== null) {
            $consulta->whereRaw(self::PROVINCIA.' = ?', [$filtro->provinciaCodigo]);
        }

        if ($filtro->municipio !== null && $filtro->municipio !== '') {
            $this->filtrarMunicipio($consulta, NombreDeMunicipio::clave($filtro->municipio));
        }

        if ($filtro->desde !== null) {
            $consulta->whereDate('s.publicada_en', '>=', $filtro->desde);
        }

        if ($filtro->hasta !== null) {
            $consulta->whereDate('s.publicada_en', '<=', $filtro->hasta);
        }

        if ($filtro->bbox !== null) {
            $consulta
                ->whereBetween('t.latitud', [$filtro->bbox['minLat'], $filtro->bbox['maxLat']])
                ->whereBetween('t.longitud', [$filtro->bbox['minLng'], $filtro->bbox['maxLng']]);
        }

        $filas = $consulta->get()->all();
        $truncado = count($filas) > $limite;

        return [
            'puntos' => array_map(
                static fn (object $fila): array => [
                    'id' => (int) $fila->id,
                    'estado' => (string) $fila->estado,
                    'hectareas' => (string) $fila->hectareas_solicitadas,
                    'fecha' => $fila->fecha === null ? null : (string) $fila->fecha,
                    'departamento_codigo' => $fila->departamento_codigo === null ? null : (string) $fila->departamento_codigo,
                    'provincia_codigo' => $fila->provincia_codigo === null ? null : (string) $fila->provincia_codigo,
                    'municipio' => NombreDeMunicipio::limpio($fila->municipio) ?: null,
                    'terreno' => (string) $fila->terreno,
                    'cliente' => (string) $fila->cliente,
                    'latitud' => (float) $fila->latitud,
                    'longitud' => (float) $fila->longitud,
                ],
                array_slice($filas, 0, $limite),
            ),
            'truncado' => $truncado,
        ];
    }

    /** {@inheritDoc} */
    public function municipios(): array
    {
        $unicos = [];

        foreach ($this->valoresDeMunicipio() as $valor) {
            $clave = NombreDeMunicipio::clave($valor);

            if ($clave !== '' && ! isset($unicos[$clave])) {
                $unicos[$clave] = NombreDeMunicipio::limpio($valor);
            }
        }

        ksort($unicos);

        return array_map(
            static fn (string $clave, string $nombre): array => ['clave' => $clave, 'nombre' => $nombre],
            array_keys($unicos),
            array_values($unicos),
        );
    }

    private function base(): Builder
    {
        return SolicitudServicio::query()
            ->from('sol_solicitudes_servicio as s')
            ->join('sol_terrenos as t', 't.id', '=', 's.terreno_id')
            ->join('sol_clientes as c', 'c.id', '=', 's.cliente_id')
            ->where('s.estado', '!=', EstadoSolicitud::Borrador->value)
            ->whereNull('s.deleted_at')
            ->toBase();
    }

    /**
     * Todos los textos distintos de municipio (tal como se escribieron), para agruparlos por clave.
     *
     * @return list<string>
     */
    private function valoresDeMunicipio(): array
    {
        return $this->base()
            ->selectRaw(self::MUNICIPIO.' as municipio')
            ->distinct()
            ->pluck('municipio')
            ->filter(static fn ($valor): bool => is_string($valor) && trim($valor) !== '')
            ->values()
            ->all();
    }

    /** Filtra por igualdad normalizada: los textos distintos que comparten la clave, comparados en la base como están. */
    private function filtrarMunicipio(Builder $consulta, string $clave): void
    {
        $textos = array_values(array_filter(
            $this->valoresDeMunicipio(),
            static fn (string $valor): bool => NombreDeMunicipio::clave($valor) === $clave,
        ));

        if ($textos === []) {
            $consulta->whereRaw('1 = 0');

            return;
        }

        $consulta->whereRaw(self::MUNICIPIO.' in ('.implode(',', array_fill(0, count($textos), '?')).')', $textos);
    }
}
