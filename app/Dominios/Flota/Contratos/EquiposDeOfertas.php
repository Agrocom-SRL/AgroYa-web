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
     * Los equipos, también los ya cerrados, que comparten operador o dron con este, incluido él mismo: quien ya tiene un
     * trabajo con uno está ocupado para los demás.
     *
     * @return list<int>
     */
    public function conLosMismosIntegrantes(int $equipoId): array;
}
