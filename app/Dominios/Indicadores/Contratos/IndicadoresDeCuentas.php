<?php

namespace App\Dominios\Indicadores\Contratos;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/** El indicador de color para el panel (ADR 0111). Nunca sale por la API de las apps. */
interface IndicadoresDeCuentas
{
    /** Calcula y guarda la posición de una cuenta; no hace nada si no es cliente ni operador o es de revisión. */
    public function refrescar(int $usuarioId): void;

    /** Lo mismo a partir de un registro: `cliente`, `proveedor` u `operador`. */
    public function refrescarEntidad(string $entidad, int $id): void;

    /**
     * Calcula esa cuenta y devuelve el detalle. `$puede(permiso)` decide qué hechos se cuentan; los demás solo suman
     * en `ocultos`. Sin él no se muestra ninguno.
     *
     * @param  (\Closure(string): bool)|null  $puede
     * @return array{posicion: int, nivel: string, ultima_actividad: ?Carbon, hechos: list<array{tipo: string, fecha: \DateTimeInterface, puntos: int, url: ?string}>, promedio: ?array{valor: string, cantidad: int, puntos: int}, ocultos: int, suspendida: bool, puntos: int, cantidad_de_hechos: int}|null
     */
    public function deFicha(int $usuarioId, ?\Closure $puede = null): ?array;

    /** @return array<string, array<string, int>> tipo => nivel => cuántas cuentas. */
    public function resumen(): array;

    /** @return list<string> los niveles, de peor riesgo a más inactivo. */
    public function niveles(): array;

    /**
     * @param  list<string>  $tipos  los que el rol puede ver
     * @param  list<int>|null  $soloUsuarios  los que encontró el buscador; con él se mira cualquier nivel.
     * @return LengthAwarePaginator<int, \stdClass> de mayor a menor riesgo; sin `$todas` ni `$nivel`, solo las que requieren atención o más.
     */
    public function porRevisar(array $tipos, ?string $nivel, bool $todas, ?array $soloUsuarios = null, int $porPagina = 20, bool $cerradas = false, ?string $orden = null): LengthAwarePaginator;

    /** @param  list<string>  $tipos */
    public function porAtender(array $tipos): int;
}
