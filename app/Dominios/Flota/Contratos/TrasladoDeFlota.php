<?php

namespace App\Dominios\Flota\Contratos;

/** Mueve la flota de un operador a su propia cuenta de proveedor (ADR 0119). Quien llama abre la transacción. */
interface TrasladoDeFlota
{
    /**
     * Todos los equipos que el operador ha tenido, también los cerrados.
     *
     * @return list<int>
     */
    public function equiposDelOperador(int $operadorId): array;

    /**
     * Sus drones dentro del proveedor de origen: los que registró su cuenta y los de sus equipos abiertos, sin los que hoy vuela otro.
     *
     * @return array<int, string> id => marca y modelo
     */
    public function dronesDe(int $operadorId, int $usuarioId, int $proveedorId): array;

    /** Pasa esos drones al destino. Sus equipos abiertos se cierran y se vuelven a armar allí; la historia queda en el origen. */
    public function trasladar(int $operadorId, int $usuarioId, int $origenId, int $destinoId): void;
}
