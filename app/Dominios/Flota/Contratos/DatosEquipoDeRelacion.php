<?php

namespace App\Dominios\Flota\Contratos;

/** Un equipo visto desde una ficha del panel: quién opera y con qué dron (ver {@see RelacionesDeFlota}). */
final readonly class DatosEquipoDeRelacion
{
    /** @param list<int> $fotos ids de las fotos del dron que no fueron rechazadas */
    public function __construct(
        public int $equipoId,
        public int $operadorId,
        public int $dronId,
        public string $dron,
        public string $dronEstado,
        public string $capacidadTanqueL,
        public array $fotos = [],
    ) {}
}
