<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * El nombre que ven las apps de un proveedor (ADR 0115). Es el de la ficha, salvo en un `tercero` (registro heredado con
 * varios operadores): ahí se muestra a la persona operadora que atiende, nunca la persona titular (ni su teléfono, sus
 * contactos o su foto). El panel usa el de la ficha.
 */
final class NombreVisibleDelProveedor
{
    public function __construct(private readonly LecturaProveedores $proveedores) {}

    public function de(DatosProveedor $proveedor, ?int $operadorId = null): string
    {
        if ($proveedor->tipo !== 'tercero') {
            return $proveedor->nombre;
        }

        $nombre = trim((string) $this->operadorVisible($proveedor, $operadorId)?->nombre);

        return $nombre !== '' ? $nombre : (string) __('proveedores.nombre_sin_operador');
    }

    /** La persona de un `tercero` que se muestra: la del equipo, si no la primera que no sea titular y si no la primera. */
    public function operadorVisible(DatosProveedor $proveedor, ?int $operadorId = null): ?DatosOperador
    {
        $operador = $operadorId === null ? null : $this->proveedores->operador($operadorId);

        if ($operador !== null && $operador->proveedorId === $proveedor->id) {
            return $operador;
        }

        $operadores = $this->proveedores->operadoresDe($proveedor->id);
        $ajenos = array_values(array_filter($operadores, static fn (DatosOperador $o): bool => $o->usuarioId !== $proveedor->usuarioTitularId));

        return $ajenos[0] ?? $operadores[0] ?? null;
    }
}
