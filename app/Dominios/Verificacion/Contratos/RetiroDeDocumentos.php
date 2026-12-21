<?php

namespace App\Dominios\Verificacion\Contratos;

/**
 * Retira los documentos de un sujeto de otro módulo (el cliente, de `Solicitudes`; el proveedor y el operador, de
 * `Proveedores`) cuando su cuenta se elimina (ADR 0047): borra los archivos y las filas, porque son datos
 * personales y el borrado lógico no los protege.
 */
interface RetiroDeDocumentos
{
    /**
     * @param  string  $sujetoTipo  `cliente`, `proveedor` u `operador`.
     * @param  list<int>  $sujetoIds
     * @return list<int> los documentos retirados, para que quien llama redacte también su bitácora.
     */
    public function retirar(string $sujetoTipo, array $sujetoIds): array;
}
