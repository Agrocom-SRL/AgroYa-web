<?php

namespace App\Dominios\Legal\Infraestructura;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use App\Dominios\Legal\Contratos\VersionLegalVigente;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;

/**
 * La vigente de un documento es su última versión publicada (`publicada_en` no nulo), ordenada por fecha de
 * publicación: nunca la de `vigente_desde` más lejana en el futuro, para que una versión publicada hoy con
 * vigencia desde mañana no deje huérfana a la página mientras tanto.
 */
final class DocumentosLegalesPublicosEloquent implements DocumentosLegalesPublicos
{
    public function vigente(string $clave): ?VersionLegalVigente
    {
        $version = LegVersion::query()
            ->publicadas()
            ->whereHas('documento', fn ($query) => $query->where('clave', $clave))
            ->orderByDesc('publicada_en')
            ->orderByDesc('id')
            ->first();

        return $version === null ? null : $this->comoValor($clave, $version);
    }

    public function todasVigentes(): array
    {
        $vigentes = [];

        foreach (LegDocumento::CLAVES as $clave) {
            $version = $this->vigente($clave);

            if ($version !== null) {
                $vigentes[$clave] = $version;
            }
        }

        return $vigentes;
    }

    private function comoValor(string $clave, LegVersion $version): VersionLegalVigente
    {
        return new VersionLegalVigente(
            $version->id,
            $clave,
            $version->version,
            (string) $version->vigente_desde?->toDateString(),
            $version->contenido,
        );
    }
}
