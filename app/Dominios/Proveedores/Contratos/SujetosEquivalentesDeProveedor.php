<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Un proveedor independiente es su propio operador (ADR 0028): la misma persona, la misma cuenta, dos filas
 * (`prv_proveedores` y `prv_operadores`). Verificacion no conoce esa regla de Proveedores — la pide por acá para
 * saber, al leer los documentos de un sujeto, bajo qué otros sujetos puede haber quedado un documento de la
 * misma persona.
 */
interface SujetosEquivalentesDeProveedor
{
    /**
     * Los pares (sujeto_tipo, sujeto_id) cuyos documentos cuentan como los de este sujeto: siempre el propio
     * y, si es la persona de un proveedor independiente, también el otro lado (proveedor con operador, u
     * operador con proveedor) de esa misma persona. Para `dron` y `cliente` siempre es solo el propio.
     *
     * @return list<array{tipo: string, id: int}>
     */
    public function de(string $sujetoTipo, int $sujetoId): array;
}
