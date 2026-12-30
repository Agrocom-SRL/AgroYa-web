<?php

namespace App\Dominios\Indicadores\Contratos;

/** Clientes (Solicitudes) y operadores (Proveedores). Se registra con la etiqueta `indicadores.directorios`. */
interface DirectorioDeSujetos
{
    /** `cliente` u `operador`. */
    public function tipo(): string;

    /** @return list<int> ids de las cuentas de este tipo. */
    public function usuarios(): array;

    public function sujeto(int $usuarioId): ?SujetoDelIndicador;

    /** La cuenta de un registro suyo (`cliente`, `proveedor` u `operador`), o `null` si no es de este directorio. */
    public function usuarioDe(string $entidad, int $id): ?int;

    /**
     * Cómo se muestra cada cuenta en el panel; `suspendible` es que hoy está aprobada.
     *
     * @param  list<int>  $usuarioIds
     * @return array<int, array{id: int, nombre: string, suspendible: bool}> por usuario.
     */
    public function fichas(array $usuarioIds): array;

    /** @return list<int> los usuarios cuyo nombre contiene el texto. */
    public function buscar(string $texto): array;
}
