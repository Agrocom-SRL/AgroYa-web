<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;

/**
 * Caso de uso: qué proveedor de mapa usa cualquier editor o mapa del panel (tarea 79, HU-56; ADR 0080).
 *
 * Regla única: con `mapas.google_maps_api_key` cargada y no vacía, Google Maps; sin ella, Leaflet + Esri. Ya no hay
 * preferencia guardada (`mapas.proveedor_preferido` se retiró): quien quiere Leaflet no carga la llave.
 *
 * La llave SOLO se devuelve cuando el proveedor es Google (no viaja al HTML de un editor que usa Leaflet).
 */
final class ResolverProveedorMapa
{
    public function __construct(private readonly LecturaConfiguracion $lectura) {}

    /** @return array{proveedor: 'google'|'leaflet', googleMapsApiKey: ?string} */
    public function ejecutar(): array
    {
        $llave = $this->lectura->valor('mapas.google_maps_api_key');

        if ($llave !== null && trim($llave) !== '') {
            return ['proveedor' => 'google', 'googleMapsApiKey' => trim($llave)];
        }

        return ['proveedor' => 'leaflet', 'googleMapsApiKey' => null];
    }
}
