<?php

namespace App\Dominios\Legal\Aplicacion;

use App\Dominios\Legal\Dominio\Excepciones\BorradorCambiado;
use App\Dominios\Legal\Dominio\Excepciones\VersionYaPublicada;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Crea o actualiza el borrador (`publicada_en` NULL) de un documento legal (ADR 0099 punto 7). Un documento tiene
 * a lo sumo un borrador a la vez: si ya existe, esta operación lo reemplaza; si no, crea uno nuevo con la versión
 * siguiente (`AAAA-N`, año y número de versión del documento en ese año). Nunca toca una versión ya publicada
 * (invariante 2 de `CLAUDE.md`, en espíritu).
 */
final class GuardarBorradorDeDocumento
{
    /**
     * @param  array<string, mixed>  $contenido
     * @param  string|null  $huella  la de lo que se abrió ({@see HuellaDelBorrador}); null no compara
     *
     * @throws BorradorCambiado si ya no coincide: la comparación y la escritura van con el documento bloqueado.
     */
    public function ejecutar(string $documentoClave, array $contenido, ?string $huella = null): LegVersion
    {
        return DB::transaction(function () use ($documentoClave, $contenido, $huella): LegVersion {
            $documento = LegDocumento::query()->where('clave', $documentoClave)->lockForUpdate()->firstOrFail();

            if ($huella !== null && ! hash_equals(HuellaDelBorrador::de($documento, bloqueando: true), $huella)) {
                throw new BorradorCambiado;
            }

            return $this->escribir($documento, $contenido);
        });
    }

    /** @param  array<string, mixed>  $contenido */
    private function escribir(LegDocumento $documento, array $contenido): LegVersion
    {
        $borrador = $documento->versiones()->borradores()->latest('id')->lockForUpdate()->first();

        if ($borrador !== null) {
            $borrador->update(['contenido' => $contenido]);

            return $borrador->fresh();
        }

        return LegVersion::query()->create([
            'documento_id' => $documento->id,
            'version' => $this->siguienteVersion($documento),
            'contenido' => $contenido,
        ]);
    }

    /**
     * Edita el contenido de una versión que todavía no se publicó.
     *
     * @param  array<string, mixed>  $contenido
     *
     * @throws VersionYaPublicada si la versión ya está publicada.
     */
    public function editar(int $versionId, array $contenido): LegVersion
    {
        $version = LegVersion::query()->findOrFail($versionId);

        if (! $version->esBorrador()) {
            throw new VersionYaPublicada;
        }

        $version->update(['contenido' => $contenido]);

        return $version->fresh();
    }

    private function siguienteVersion(LegDocumento $documento): string
    {
        $anio = (int) Carbon::now()->format('Y');

        $numero = $documento->versiones()
            ->lockForUpdate()
            ->get()
            ->filter(fn (LegVersion $version): bool => str_starts_with($version->version, "{$anio}-"))
            ->map(fn (LegVersion $version): int => (int) (explode('-', $version->version)[1] ?? 0))
            ->max() ?? 0;

        return "{$anio}-".($numero + 1);
    }
}
