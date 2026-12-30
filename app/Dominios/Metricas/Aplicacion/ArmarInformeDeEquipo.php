<?php

namespace App\Dominios\Metricas\Aplicacion;

use App\Dominios\Metricas\Contratos\LecturaActividadDeOperadores;
use App\Dominios\Metricas\Dominio\PeriodoDeInforme;
use App\Dominios\Proveedores\Contratos\FichasDeProveedores;

/**
 * El informe del equipo Agrocom frente a los independientes. «Activo» es el operador que en el periodo recibió un aviso, ofertó
 * o tuvo un trabajo adjudicado; solo esos entran en la tabla y en los totales. Es del equipo quien tiene prioridad HOY
 * (`DatosProveedor::tienePrioridad()`): la marca no guarda historial. Solo cantidades; sin operadores, el promedio es `null`.
 */
final class ArmarInformeDeEquipo
{
    public function __construct(
        private readonly LecturaActividadDeOperadores $actividad,
        private readonly FichasDeProveedores $fichas,
    ) {}

    /**
     * @return array{
     *     equipo: array{activos: int, trabajos: int, hectareas: numeric-string, hectareas_por_operador: ?numeric-string},
     *     independientes: array{activos: int, trabajos: int, hectareas: numeric-string, hectareas_por_operador: ?numeric-string},
     *     operadores: list<array{proveedor_id: int, nombre: string, del_equipo: bool, avisos: int, ofertas: int, trabajos: int, hectareas: numeric-string}>
     * }
     */
    public function ejecutar(PeriodoDeInforme $periodo): array
    {
        $avisos = $this->actividad->avisos($periodo->inicio, $periodo->fin);
        $ofertas = $this->actividad->ofertas($periodo->inicio, $periodo->fin);
        $adjudicados = $this->actividad->adjudicados($periodo->inicio, $periodo->fin);

        $ids = array_keys($avisos + $ofertas + $adjudicados);
        $fichas = $this->fichas->porIds($ids);
        $operadores = [];

        foreach ($ids as $id) {
            $ficha = $fichas[$id] ?? null;
            $operadores[] = [
                'proveedor_id' => $id,
                'nombre' => $ficha === null ? "#{$id}" : $ficha->nombre,
                'del_equipo' => $ficha !== null && $ficha->tienePrioridad(),
                'avisos' => $avisos[$id] ?? 0,
                'ofertas' => $ofertas[$id] ?? 0,
                'trabajos' => $adjudicados[$id]['trabajos'] ?? 0,
                'hectareas' => $adjudicados[$id]['hectareas'] ?? '0.0000',
            ];
        }

        usort($operadores, fn (array $a, array $b): int => bccomp($b['hectareas'], $a['hectareas'], 4)
            ?: [$b['trabajos'], $a['nombre'], $a['proveedor_id']] <=> [$a['trabajos'], $b['nombre'], $b['proveedor_id']]);

        return [
            'equipo' => $this->totales($operadores, true),
            'independientes' => $this->totales($operadores, false),
            'operadores' => $operadores,
        ];
    }

    /**
     * @param  list<array{del_equipo: bool, trabajos: int, hectareas: numeric-string}>  $operadores
     * @return array{activos: int, trabajos: int, hectareas: numeric-string, hectareas_por_operador: ?numeric-string}
     */
    private function totales(array $operadores, bool $delEquipo): array
    {
        $grupo = array_filter($operadores, fn (array $o): bool => $o['del_equipo'] === $delEquipo);
        $activos = count($grupo);
        $hectareas = array_reduce($grupo, fn (string $suma, array $o): string => bcadd($suma, $o['hectareas'], 4), '0.0000');

        return [
            'activos' => $activos,
            'trabajos' => array_sum(array_column($grupo, 'trabajos')),
            'hectareas' => $hectareas,
            // Mitad hacia arriba a 2 decimales (bcdiv trunca).
            'hectareas_por_operador' => $activos === 0 ? null : bcadd(bcdiv($hectareas, (string) $activos, 6), '0.005', 2),
        ];
    }
}
