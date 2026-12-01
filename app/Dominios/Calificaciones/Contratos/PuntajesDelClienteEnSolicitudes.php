<?php

namespace App\Dominios\Calificaciones\Contratos;

/** El puntaje que un cliente dio a sus servicios, para los listados de otros módulos. */
interface PuntajesDelClienteEnSolicitudes
{
    /**
     * @param  list<int>  $solicitudIds
     * @return array<int, int> solicitud => estrellas que dio el cliente; las que no calificó no aparecen
     */
    public function deLasSolicitudes(int $clienteId, array $solicitudIds): array;
}
