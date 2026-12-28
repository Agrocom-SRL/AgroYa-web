<?php

namespace App\Dominios\Flota\Contratos;

/** Qué drones tiene una cuenta y por qué todavía no puede ofertar, si no puede (ADR 0103). */
interface FlotaDeLaCuenta
{
    /**
     * Los drones de la cuenta, sin los dados de baja. Con `$operadorId` y varios operadores en el proveedor, solo los que
     * registró ese operador o con los que tiene un equipo abierto; con uno solo (o sin `$operadorId`), todos los del proveedor.
     *
     * @return list<DatosDronDeCuenta>
     */
    public function dronesDe(int $proveedorId, ?int $operadorId = null): array;

    /**
     * Por qué el proveedor no tiene hoy un equipo apto, con la misma regla que {@see LecturaEquipos::aptosDe()}: los motivos del
     * equipo que está más cerca de serlo, o los de `$equipoId` si se pide uno.
     *
     * @return list<string> códigos estables (`MotivoNoApto`); vacío si puede ofertar.
     */
    public function motivosDeNoAptitud(int $proveedorId, ?int $equipoId = null): array;
}
