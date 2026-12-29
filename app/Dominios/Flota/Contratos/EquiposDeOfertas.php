<?php

namespace App\Dominios\Flota\Contratos;

/** El equipo con el que se hizo una oferta, aunque el operador ya use otro dron como principal (ADR 0105). */
interface EquiposDeOfertas
{
    /**
     * El equipo de una oferta, si todavía puede cumplirla: es apto hoy o lo reemplazó otro equipo apto del mismo operador y su
     * dron sigue aprobado y no lo vuela otro operador. `null` si no.
     */
    public function disponible(int $proveedorId, int $equipoId): ?DatosEquipoApto;

    /**
     * Los equipos, también los ya cerrados, de estos operadores.
     *
     * @param  list<int>  $operadorIds
     * @return list<int>
     */
    public function delOperador(array $operadorIds): array;
}
