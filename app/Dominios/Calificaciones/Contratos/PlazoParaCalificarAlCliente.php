<?php

namespace App\Dominios\Calificaciones\Contratos;

/**
 * Si el proveedor de un servicio todavía puede calificar al cliente (ADR 0031 y 0052), para que la
 * lista de servicios del proveedor no replique la regla del plazo.
 */
interface PlazoParaCalificarAlCliente
{
    /**
     * Para cada solicitud: `true` si el proveedor aún no calificó al cliente y el plazo de calificación
     * sigue abierto desde la fecha dada (`finalizada_en` o `rescindida_en`); `false` si ya calificó, si
     * el plazo venció o si la solicitud no se puede calificar (fecha nula).
     *
     * @param  array<int, string|null>  $calificableDesde  id de solicitud => instante ISO 8601 desde el que corre el plazo.
     * @return array<int, bool>
     */
    public function puedenCalificar(array $calificableDesde): array;
}
