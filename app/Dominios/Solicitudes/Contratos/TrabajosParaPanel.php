<?php

namespace App\Dominios\Solicitudes\Contratos;

/** Los trabajos adjudicados a unos equipos, para las fichas de operador y de dron del panel. */
interface TrabajosParaPanel
{
    /**
     * @param  list<int>  $equipoIds
     * @return list<array{id: int, propiedad: string, estado: string, tono: string, hectareas: string, equipo_id: int, foto_id: ?int}> el más reciente primero, hasta 15
     */
    public function deEquipos(array $equipoIds): array;

    /** @param  list<int>  $equipoIds */
    public function totalDeEquipos(array $equipoIds): int;
}
