<?php

namespace App\Dominios\Flota\Contratos;

/** El dron que la cuenta elige al ofertar (ADR 0118): pasa a ser el principal de quien oferta, con las reglas de «elegir principal». */
interface DronDeOferta
{
    /**
     * Se llama dentro de la transacción de la oferta.
     *
     * @return int el equipo de la cuenta con ese dron
     *
     * @throws DronNoElegible
     */
    public function equipoConDron(int $usuarioId, int $proveedorId, int $dronId): int;
}
