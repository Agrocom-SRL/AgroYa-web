<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Lo que el mapa del panel lee de las solicitudes: un punto por solicitud publicada, ubicado en el centroide de su
 * terreno (ADR 0062). Solo para el panel; nada de esto sale por `/api`.
 */
interface LecturaMapaDeSolicitudes
{
    /**
     * Los puntos que cumplen el filtro, del más reciente al más antiguo, hasta `$limite`. `truncado` dice que había más
     * y quedaron fuera.
     *
     * @return array{puntos: list<array<string, mixed>>, truncado: bool}
     */
    public function puntos(FiltroDelMapa $filtro, int $limite): array;

    /**
     * Los municipios distintos de las solicitudes publicadas, normalizados (sin mayúsculas, acentos ni espacios de
     * más): `clave` es el valor del filtro y `nombre`, cómo se muestra.
     *
     * @return list<array{clave: string, nombre: string}>
     */
    public function municipios(): array;
}
