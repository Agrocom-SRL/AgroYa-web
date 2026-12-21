<?php

namespace App\Dominios\Legal\Aplicacion;

use App\Dominios\Legal\Dominio\Excepciones\VersionYaPublicada;
use App\Dominios\Legal\Infraestructura\DocumentosLegalesPublicosEloquent;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Support\Carbon;

/**
 * Publica el borrador de un documento legal (ADR 0099 punto 7): fija `publicada_en`, `publicada_por` y
 * `vigente_desde`, y desde ese momento es inmutable. Publicar una versión nueva no toca la anterior: la vigente
 * pasa a ser la de publicación más reciente ({@see DocumentosLegalesPublicosEloquent}).
 */
final class PublicarVersionDeDocumento
{
    /** @throws VersionYaPublicada si la versión ya está publicada. */
    public function ejecutar(int $versionId, int $autorId, ?string $vigenteDesde = null): LegVersion
    {
        $version = LegVersion::query()->findOrFail($versionId);

        if (! $version->esBorrador()) {
            throw new VersionYaPublicada;
        }

        $version->update([
            'publicada_en' => Carbon::now(),
            'publicada_por' => $autorId,
            'vigente_desde' => $vigenteDesde ?? Carbon::now()->toDateString(),
        ]);

        return $version->fresh();
    }
}
