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
        /**
         * La oficina comprobó su identidad en persona y lo aprobó sin todos sus documentos (ADR 0062). Esa
         * verificación habilita al operador para operar, igual que al cliente (enmienda 2026-12-21): quien
         * calcula la aptitud de un equipo lo cuenta como documentado aunque le falten documentos de verdad.
         */
        public bool $verificadaPorOficina = false,
        /** El celular de su cuenta; solo se entrega a quien el operador atiende. */
        public ?string $telefono = null,
    ) {}
}
