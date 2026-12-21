<?php

namespace App\Dominios\Legal\Contratos;

/**
 * Lectura pública de las versiones vigentes de los documentos legales (ADR 0099 punto 7). Lo usa `Seguridad` para
 * las constancias de aceptación de cuenta (términos y privacidad) sin importar el modelo Eloquent de `Legal`
 * (ADR 0003, regla 2) y lo usa el propio módulo `Legal` para su API pública y sus páginas web.
 */
interface DocumentosLegalesPublicos
{
    /** La vigente de un documento (`App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento::CLAVES`), o `null` si todavía no se publicó ninguna. */
    public function vigente(string $clave): ?VersionLegalVigente;

    /**
     * Las vigentes de los cinco documentos, por clave. Una clave sin versión publicada no aparece.
     *
     * @return array<string, VersionLegalVigente>
     */
    public function todasVigentes(): array;
}
