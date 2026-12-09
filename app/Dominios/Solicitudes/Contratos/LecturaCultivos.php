<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * El catálogo de tipos de cultivo que el administrador mantiene, de solo lectura. Lo lee la API
 * pública del catálogo para que la app del cliente los ofrezca como sugerencias.
 */
interface LecturaCultivos
{
    /**
     * Los cultivos activos: primero los de categoría `cultivo` y después los de `pastura`; dentro de cada grupo, por nombre.
     *
     * @return list<array{id: int, nombre: string, categoria: string}>
     */
    public function activos(): array;
}
