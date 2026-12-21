<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Lo que otro módulo muestra de una solicitud cuando solo conoce su id: de qué
 * terreno y de qué cliente es, y qué se aplicó; `rescindida` dice si terminó por rescisión.
 * `republicadaEnId` es el id de su copia si una cancelada ya se volvió a publicar (ADR 0064), nulo
 * si no. DTO de primitivos, sin modelos Eloquent (ADR 0003). Hectáreas como string (invariante 6 de CLAUDE.md).
 */
final readonly class DatosContextoSolicitud
{
    public function __construct(
        public int $id,
        public string $terrenoNombre,
        public ?string $cultivo,
        public string $tipoAplicacion,
        public string $hectareasSolicitadas,
        public string $estado,
        public int $clienteId,
        public string $clienteNombre,
        public ?int $proveedorId,
        public bool $rescindida = false,
        public int $clienteUsuarioId = 0,
        public ?string $departamentoCodigo = null,
        public ?string $provinciaCodigo = null,
        public ?int $republicadaEnId = null,
    ) {}

    /** Etiqueta corta para tablas y listas: «#31 · Lote Norte». */
    public function etiqueta(): string
    {
        return "#{$this->id} · {$this->terrenoNombre}";
    }
}
