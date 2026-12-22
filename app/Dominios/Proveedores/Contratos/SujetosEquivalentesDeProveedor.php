<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Un proveedor independiente es su propio operador (ADR 0028): la misma persona, la misma cuenta, dos filas
 * (`prv_proveedores` y `prv_operadores`). Desde la enmienda del 2026-12-21 al ADR 0101 (punto 3), la misma
 * equivalencia vale para un `tercero` o `propio` cuyo titular (`usuario_titular_id`) es también uno de sus
 * propios operadores (`usuario_id`) — el mismo criterio inequívoco que usa la migración que trasladó sus
 * documentos. Verificacion no conoce esa regla de Proveedores — la pide por acá para saber, al leer los
 * documentos de un sujeto, bajo qué otros sujetos puede haber quedado un documento de la misma persona.
 */
interface SujetosEquivalentesDeProveedor
{
    /**
     * Los pares (sujeto_tipo, sujeto_id) cuyos documentos cuentan como los de este sujeto: siempre el propio
     * y, si es la persona de un proveedor cuyo titular es también uno de sus operadores (siempre el
     * independiente; también un `tercero` o `propio` en ese mismo caso), también el otro lado (proveedor con
     * operador, u operador con proveedor) de esa misma persona. Para `dron` y `cliente` siempre es solo el propio.
     *
     * @return list<array{tipo: string, id: int}>
     */
    public function de(string $sujetoTipo, int $sujetoId): array;
}
