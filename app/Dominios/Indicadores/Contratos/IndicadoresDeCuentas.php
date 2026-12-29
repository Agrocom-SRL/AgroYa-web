<?php

namespace App\Dominios\Indicadores\Contratos;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** El indicador de color para el panel (ADR 0111). Nunca sale por la API de las apps. */
interface IndicadoresDeCuentas
{
    /** Calcula y guarda la posición de una cuenta; no hace nada si no es cliente ni operador o es de revisión. */
    public function refrescar(int $usuarioId): void;

    /** Lo mismo a partir de un registro: `cliente`, `proveedor` u `operador`. */
    public function refrescarEntidad(string $entidad, int $id): void;

    /**
     * Filtra por nivel u ordena por posición un listado. No calcula: las cuentas sin posición van al final.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $consulta
     */
    public function aplicar(Builder $consulta, string $tipo, string $columnaUsuario, ?string $nivel, ?string $orden): void;

    /**
     * @param  list<int>  $usuarioIds
     * @return array<int, array{posicion: int, nivel: string}> la posición guardada, en una sola consulta.
     */
    public function deListado(array $usuarioIds): array;

    /**
     * Calcula esa cuenta y devuelve el detalle. `$puede(permiso)` decide qué hechos se cuentan; los demás solo suman
     * en `ocultos`. Sin él no se muestra ninguno.
     *
     * @param  (\Closure(string): bool)|null  $puede
     * @return array{posicion: int, nivel: string, ultima_actividad: ?Carbon, hechos: list<array{tipo: string, fecha: \DateTimeInterface, puntos: int, url: ?string}>, promedio: ?array{valor: string, cantidad: int, puntos: int}, ocultos: int}|null
     */
    public function deFicha(int $usuarioId, ?\Closure $puede = null): ?array;

    /** @return array<string, array<string, int>> tipo => nivel => cuántas cuentas. */
    public function resumen(): array;

    /** @return list<string> los niveles, de peor riesgo a más inactivo. */
    public function niveles(): array;
}
