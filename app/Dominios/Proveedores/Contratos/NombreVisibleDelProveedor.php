<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * El nombre que ven las apps de un proveedor (ADR 0115). Es el de la ficha, salvo en un `tercero` (registro heredado con
 * varios operadores): ahí se muestra a la persona operadora que atiende, nunca la persona titular. El panel usa el de la ficha.
 */
final class NombreVisibleDelProveedor
{
    public function __construct(private readonly LecturaProveedores $proveedores) {}

    public function de(DatosProveedor $proveedor, ?int $operadorId = null): string
    {
        if ($proveedor->tipo !== 'tercero') {
            return $proveedor->nombre;
        }

        $operador = $operadorId === null ? null : $this->proveedores->operador($operadorId);

        if ($operador === null || $operador->proveedorId !== $proveedor->id) {
            // Sin equipo conocido: el primer operador que no sea el titular y, si no hay otro, el primero.
            $operadores = $this->proveedores->operadoresDe($proveedor->id);
            $ajenos = array_values(array_filter($operadores, static fn (DatosOperador $o): bool => $o->usuarioId !== $proveedor->usuarioTitularId));
            $operador = $ajenos[0] ?? $operadores[0] ?? null;
        }

        return $operador !== null && trim($operador->nombre) !== '' ? $operador->nombre : $proveedor->nombre;
    }
}
