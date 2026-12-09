<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Contratos\EstadoDeCalificacionDeLasSolicitudes;
use App\Dominios\Calificaciones\Dominio\AutorCalificacion;
use App\Dominios\Calificaciones\Dominio\PlazoDeCalificacion;
use App\Dominios\Calificaciones\Dominio\SujetoCalificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Flota\Contratos\LecturaOperadoresDeEquipos;
use DateTimeImmutable;

/**
 * Implementa {@see EstadoDeCalificacionDeLasSolicitudes} por lote con la misma regla de
 * `ConsultarCalificacionesDelServicio::estado()` (plazo de `PlazoDeCalificacion`, sujetos de `SujetosDelServicio`).
 */
final class ConsultarEstadoDeCalificacionDeLasSolicitudes implements EstadoDeCalificacionDeLasSolicitudes
{
    public function __construct(
        private readonly ParametrosDeCalificacion $parametros,
        private readonly LecturaOperadoresDeEquipos $operadores,
    ) {}

    public function delCliente(array $solicitudes): array
    {
        if ($solicitudes === []) {
            return [];
        }

        $equipos = [];
        foreach ($solicitudes as $datos) {
            if ($datos['desde'] !== null && $datos['equipo_id'] !== null) {
                $equipos[$datos['equipo_id']] = $datos['equipo_id'];
            }
        }

        $operadores = $this->operadores->operadoresDe(array_values($equipos));
        $hechas = $this->hechas(array_keys($solicitudes), AutorCalificacion::Cliente);
        $resultado = [];

        foreach ($solicitudes as $id => $datos) {
            $sujetos = [];
            if ($datos['proveedor_id'] !== null) {
                $sujetos[] = SujetoCalificacion::Proveedor->value.':'.$datos['proveedor_id'];
                if ($datos['equipo_id'] !== null && isset($operadores[$datos['equipo_id']])) {
                    $sujetos[] = SujetoCalificacion::Operador->value.':'.$operadores[$datos['equipo_id']];
                }
            }

            $pendientes = array_diff($sujetos, $hechas[$id] ?? []);
            $resultado[$id] = $this->estado($datos['desde'], count($pendientes), $sujetos !== [] && $pendientes === []);
        }

        return $resultado;
    }

    public function delProveedor(array $calificableDesde): array
    {
        if ($calificableDesde === []) {
            return [];
        }

        $hechas = $this->hechas(array_keys($calificableDesde), AutorCalificacion::Proveedor);
        $resultado = [];

        foreach ($calificableDesde as $id => $desde) {
            // El proveedor califica solo al cliente: con una calificación suya sobre la solicitud, ya no queda nadie.
            $ya = array_key_exists($id, $hechas);
            $resultado[$id] = $this->estado($desde, $ya ? 0 : 1, $ya);
        }

        return $resultado;
    }

    /**
     * @param  int  $pendientes  a cuántos sujetos aún no se califica.
     * @return array{puede_calificar: bool, vence_en: ?string, ya_califico: bool}
     */
    private function estado(?string $desde, int $pendientes, bool $yaCalifico): array
    {
        $ahora = now()->toDateTimeImmutable();
        $inicio = $desde === null ? null : new DateTimeImmutable($desde);
        $dias = $this->parametros->plazoDias();

        return [
            'puede_calificar' => $inicio !== null && PlazoDeCalificacion::estaAbierto($inicio, $ahora, $dias) && $pendientes > 0,
            'vence_en' => $inicio === null ? null : PlazoDeCalificacion::venceEn($inicio, $dias)->format(DATE_ATOM),
            'ya_califico' => $yaCalifico,
        ];
    }

    /**
     * @param  list<int>  $solicitudIds
     * @return array<int, list<string>> solicitud => `tipo:id` de los sujetos que el autor ya calificó.
     */
    private function hechas(array $solicitudIds, AutorCalificacion $autor): array
    {
        $hechas = [];

        $filas = Calificacion::query()
            ->whereIn('solicitud_id', $solicitudIds)
            ->where('autor_rol', $autor->value)
            ->get(['solicitud_id', 'sujeto_tipo', 'sujeto_id']);

        foreach ($filas as $fila) {
            $hechas[$fila->solicitud_id][] = $fila->sujeto_tipo->value.':'.$fila->sujeto_id;
        }

        return $hechas;
    }
}
