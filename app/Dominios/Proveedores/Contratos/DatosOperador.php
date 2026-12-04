<?php

namespace App\Dominios\Proveedores\Contratos;

/** Foto de un operador para los demás módulos (ver {@see LecturaProveedores}). */
final readonly class DatosOperador
{
    public function __construct(
        public int $id,
        public int $proveedorId,
        public int $usuarioId,
        public string $nombre,
        public string $estado,
        public string $disponibilidad = 'disponible',
    ) {}
}
