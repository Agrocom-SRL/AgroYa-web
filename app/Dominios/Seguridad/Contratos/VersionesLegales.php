<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Las versiones vigentes de los documentos legales y dónde leerlos (`config/legal.php`, `docs/politicas/legal.md`).
 * Cada documento tiene su versión propia: cambiar uno no obliga a aceptar de nuevo el otro.
 */
final readonly class VersionesLegales
{
    public function __construct(
        public string $terminosVersion,
        public string $terminosVigenteDesde,
        public string $terminosUrl,
        public string $privacidadVersion,
        public string $privacidadVigenteDesde,
        public string $privacidadUrl,
        public int $edadMinima,
    ) {}

    /**
     * La forma en que viaja a las apps (`GET /api/legal/vigentes` y el `422 version_legal_desactualizada`).
     *
     * @return array{terminos: array{version: string, vigente_desde: string, url: string}, privacidad: array{version: string, vigente_desde: string, url: string}, edad_minima: int}
     */
    public function comoArreglo(): array
    {
        return [
            'terminos' => ['version' => $this->terminosVersion, 'vigente_desde' => $this->terminosVigenteDesde, 'url' => $this->terminosUrl],
            'privacidad' => ['version' => $this->privacidadVersion, 'vigente_desde' => $this->privacidadVigenteDesde, 'url' => $this->privacidadUrl],
            'edad_minima' => $this->edadMinima,
        ];
    }
}
