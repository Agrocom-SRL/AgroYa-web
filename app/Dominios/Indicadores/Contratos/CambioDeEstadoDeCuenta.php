<?php

namespace App\Dominios\Indicadores\Contratos;

/** Suspender y reactivar con el caso de uso del módulo dueño de la ficha. */
interface CambioDeEstadoDeCuenta
{
    public function tipo(): string;

    /** @return bool si la suspendió ahora (no lo estaba). */
    public function suspender(int $id, string $motivo, int $actorUsuarioId): bool;

    /** Sin efecto si ya no está suspendida. `null` de actor: la tarea programada. */
    public function reactivar(int $id, ?int $actorUsuarioId): void;
}
