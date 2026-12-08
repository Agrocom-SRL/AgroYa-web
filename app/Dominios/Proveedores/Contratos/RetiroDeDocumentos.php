<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Retira los documentos de un sujeto de otro módulo (el cliente, de `Solicitudes`) cuando su cuenta se elimina (ADR 0047):
 * borra los archivos y las filas, porque son datos personales y el borrado lógico no los protege.
 */
interface RetiroDeDocumentos
{
    /**
     * @param  string  $sujetoTipo  `cliente`.
     * @param  list<int>  $sujetoIds
     */
    public function retirar(string $sujetoTipo, array $sujetoIds): void;
}
