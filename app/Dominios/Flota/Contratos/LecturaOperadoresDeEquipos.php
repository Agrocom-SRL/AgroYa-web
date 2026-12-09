<?php

namespace App\Dominios\Flota\Contratos;

/**
 * El operador de cada equipo, en una sola consulta para varios equipos (listados que no pueden
 * preguntar equipo por equipo). Igual que {@see LecturaIntegrantesDeEquipo}, no juzga vigencia.
 */
interface LecturaOperadoresDeEquipos
{
    /**
     * @param  list<int>  $equipoIds
     * @return array<int, int> equipo => operador; los equipos que no existen no aparecen.
     */
    public function operadoresDe(array $equipoIds): array;
}
