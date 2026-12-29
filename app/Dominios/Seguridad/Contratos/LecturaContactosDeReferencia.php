<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Los contactos de referencia de cuentas (ADR 0109). Quien lo usa responde por la visibilidad: la otra parte
 * solo los recibe después de adjudicar; el panel, en la ficha.
 */
interface LecturaContactosDeReferencia
{
    /**
     * @param  list<int>  $usuarioIds
     * @return array<int, list<array{nombre: string, telefono: string}>> indexado por cuenta; la que no tiene no aparece.
     */
    public function deCuentas(array $usuarioIds): array;
}
