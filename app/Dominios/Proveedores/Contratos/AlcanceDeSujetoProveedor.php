<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Si una cuenta puede gestionar a un proveedor o a un operador (invariante 5 de CLAUDE.md), para quien pregunta
 * desde otro módulo (`Verificacion`, que no conoce `prv_proveedores` ni `prv_operadores`). Promovida desde
 * `Aplicacion\AlcanceDelSolicitante` en la F-A del ADR 0100 (punto A.3): antes de esa fase, los documentos
 * vivían en este mismo módulo y llamaban directo a la clase; ahora es el contrato con el que `Verificacion`
 * la invoca sin importar `Proveedores\Aplicacion` ni su Eloquent.
 */
interface AlcanceDeSujetoProveedor
{
    /** @param  string  $sujetoTipo  `proveedor` u `operador`; cualquier otro valor (`dron`, `cliente`) no es de este módulo y no gestiona nada. */
    public function puedeGestionar(int $usuarioId, string $sujetoTipo, int $sujetoId): bool;

    /**
     * El sujeto propio de esta cuenta, sin que llegue ningún id desde la app (ADR 0100, punto B.7): su operador si
     * es un operador, o su proveedor si es el titular. `Verificacion` lo pide cuando `GET /api/verificacion` o
     * `POST /api/verificacion/documentos` llegan sin `sujeto_tipo`/`sujeto_id` (el caso normal de la app).
     *
     * @return array{tipo: string, id: int}|null `null` si la cuenta no es titular de un proveedor ni operador de ninguno.
     */
    public function sujetoPropio(int $usuarioId): ?array;
}
