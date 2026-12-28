<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Las fotos de avance de los trabajos, para la tarea de retención del servicio (ADR 0047, punto 9, y ADR 0104): duran lo
 * mismo que las del chat.
 */
interface RetencionDeAvances
{
    /** @return list<int> solicitudes con alguna foto de avance guardada (también las quitadas, por su comentario). */
    public function solicitudesConAvances(): array;

    /** Borra de verdad los archivos y las filas de una solicitud. @return int fotos borradas */
    public function purgar(int $solicitudId): int;
}
