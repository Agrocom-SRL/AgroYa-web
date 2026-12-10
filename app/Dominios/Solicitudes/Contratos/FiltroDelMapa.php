<?php

namespace App\Dominios\Solicitudes\Contratos;

use App\Dominios\Solicitudes\Dominio\GrupoDelMapa;

/**
 * Lo que pide el mapa del panel (`GET /panel/mapa/datos`). Todo es opcional salvo los grupos, que traen el valor por
 * defecto cuando la petición no los nombra.
 */
final readonly class FiltroDelMapa
{
    /**
     * @param  list<GrupoDelMapa>  $grupos
     * @param  array{minLng: float, minLat: float, maxLng: float, maxLat: float}|null  $bbox  el área visible del mapa
     */
    public function __construct(
        public array $grupos,
        public ?string $departamentoCodigo = null,
        public ?string $provinciaCodigo = null,
        public ?string $municipio = null,
        public ?string $desde = null,
        public ?string $hasta = null,
        public ?array $bbox = null,
    ) {}
}
