<?php

namespace App\Dominios\Flota\Contratos;

/** Los equipos (operador y dron) para las tarjetas de relación del panel, también los ya cerrados. */
interface RelacionesDeFlota
{
    /**
     * @param  list<int>  $equipoIds
     * @return array<int, DatosEquipoDeRelacion> por id de equipo
     */
    public function equipos(array $equipoIds): array;

    /**
     * @param  list<int>  $dronIds
     * @return array<int, int> por id de dron, la primera foto que no fue rechazada
     */
    public function miniaturas(array $dronIds): array;

    /** @return array<int, DatosEquipoDeRelacion> por id de equipo, el más reciente primero */
    public function delOperador(int $operadorId): array;

    /** @return array<int, DatosEquipoDeRelacion> por id de equipo, el más reciente primero */
    public function delDron(int $dronId): array;
}
