<?php

namespace App\Dominios\Legal\Aplicacion;

use App\Dominios\Legal\Dominio\Excepciones\BorradorCambiado;
use App\Dominios\Legal\Dominio\Excepciones\VersionYaPublicada;
use App\Dominios\Legal\Infraestructura\DocumentosLegalesPublicosEloquent;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Publica el borrador de un documento legal (ADR 0099 punto 7): fija `publicada_en`, `publicada_por` y
 * `vigente_desde`, y desde ese momento es inmutable. Publicar una versión nueva no toca la anterior: la vigente
 * pasa a ser la de publicación más reciente ({@see DocumentosLegalesPublicosEloquent}).
 */
final class PublicarVersionDeDocumento
{
    /**
     * @param  string|null  $huella  la del borrador que se revisó ({@see HuellaDelBorrador}); null no compara
     *
     * @throws VersionYaPublicada si la versión ya está publicada.
     * @throws BorradorCambiado si el borrador cambió desde que se abrió.
     */
    public function ejecutar(int $versionId, int $autorId, ?string $vigenteDesde = null, ?string $huella = null): LegVersion
    {
        // Fuera de la transacción: con REPEATABLE-READ, una lectura sin bloqueo antes de bloquear el documento
        // fijaría la foto y la huella se compararía contra un borrador viejo.
        $documentoId = LegVersion::query()->findOrFail($versionId)->documento_id;

        return DB::transaction(function () use ($documentoId, $versionId, $autorId, $vigenteDesde, $huella): LegVersion {
            $documento = LegDocumento::query()->lockForUpdate()->findOrFail($documentoId);
            $version = LegVersion::query()->lockForUpdate()->findOrFail($versionId);

            if (! $version->esBorrador()) {
                throw new VersionYaPublicada;
            }

            if ($huella !== null && ! hash_equals(HuellaDelBorrador::de($documento, bloqueando: true), $huella)) {
                throw new BorradorCambiado;
            }

            $version->update([
                'publicada_en' => Carbon::now(),
                'publicada_por' => $autorId,
                'vigente_desde' => $vigenteDesde ?? Carbon::now()->toDateString(),
            ]);

            return $version->fresh();
        });
    }
}
