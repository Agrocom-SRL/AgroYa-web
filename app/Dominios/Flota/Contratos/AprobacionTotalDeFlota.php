<?php

namespace App\Dominios\Flota\Contratos;

use App\Dominios\Compartido\Dominio\Excepciones\AprobacionTotalImposible;

/**
 * La parte de flota de «Aprobar todo» (ADR 0103). La pide `Proveedores` dentro de su transacción, con la cuenta ya aprobada: si
 * algo falla, se revierte entera.
 */
interface AprobacionTotalDeFlota
{
    /**
     * Aprueba las fotos en revisión y los drones pendientes o rechazados del operador, con o sin fotos, y garantiza que quede con
     * un equipo apto. Las fotos rechazadas solo se aprueban si el dron no tiene otra. No toca drones suspendidos ni dados de baja.
     * Idempotente.
     *
     * @return array{aprobados: list<int>, propios: list<int>} ids de los drones aprobados y, de ellos, los que registró quien aprueba.
     *
     * @throws AprobacionTotalImposible si algún dron no se puede aprobar o no queda un equipo apto.
     */
    public function aprobarTodo(int $operadorId, int $actorUsuarioId, ?string $motivo): array;
}
