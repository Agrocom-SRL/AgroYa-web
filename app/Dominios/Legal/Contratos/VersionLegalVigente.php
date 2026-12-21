<?php

namespace App\Dominios\Legal\Contratos;

/**
 * La versión vigente (= la última publicada) de un documento legal, tal como la necesita otro módulo (Seguridad,
 * para las constancias de aceptación) o la API pública: sin exponer el modelo Eloquent de `Legal` (ADR 0003, regla 2).
 */
final readonly class VersionLegalVigente
{
    /** @param  array<string, mixed>  $contenido */
    public function __construct(
        public int $id,
        public string $clave,
        public string $version,
        public string $vigenteDesde,
        public array $contenido,
    ) {}
}
