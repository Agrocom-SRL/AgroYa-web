<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Frontera de lectura de `Solicitudes` hacia quien arma la lista de servicios del proveedor (ADR 0003,
 * regla 2): DTOs primitivos, nunca el modelo Eloquent.
 */
interface LecturaServiciosDelProveedor
{
    /**
     * Los servicios que un proveedor lleva: las solicitudes `adjudicada`, `en_ejecucion`, `finalizada`,
     * `calificada` y `en_reclamo`, y las `cancelada` por rescisión, de alguno de `$equipoIds` o adjudicadas a `$proveedorId`.
     * Los activos (`adjudicada`, `en_ejecucion`) van primero; dentro de cada grupo, el más reciente
     * primero. Sin proveedor ni equipos: ninguno.
     *
     * @param  list<int>  $equipoIds  equipos en los que la cuenta es operador.
     * @return list<ServicioDelProveedor>
     */
    public function delProveedor(?int $proveedorId, array $equipoIds): array;
}
