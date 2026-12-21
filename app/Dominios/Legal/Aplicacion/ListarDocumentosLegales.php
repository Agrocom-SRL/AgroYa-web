<?php

namespace App\Dominios\Legal\Aplicacion;

use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * El catálogo de documentos legales para el editor del panel (ADR 0099 punto 7), con su versión vigente y su
 * borrador en curso si tiene uno. Crea el catálogo (`LegDocumento::CLAVES`) si todavía no existe, para que el
 * editor funcione aunque `LegalDocumentosSeeder` no haya corrido en esa base.
 */
final class ListarDocumentosLegales
{
    /** @return Collection<int, array{documento: LegDocumento, vigente: ?LegVersion, borrador: ?LegVersion, historial: EloquentCollection<int, LegVersion>}> */
    public function ejecutar(): Collection
    {
        return collect(LegDocumento::CLAVES)
            ->map(function (string $clave): LegDocumento {
                /** @var LegDocumento $documento */
                $documento = LegDocumento::query()->firstOrCreate(['clave' => $clave], ['nombre' => ucfirst(str_replace('_', ' ', $clave))]);

                return $documento;
            })
            ->map(fn (LegDocumento $documento): array => [
                'documento' => $documento,
                'vigente' => $documento->versiones()->publicadas()->orderByDesc('publicada_en')->first(),
                'borrador' => $documento->versiones()->borradores()->latest('id')->first(),
                'historial' => $documento->versiones()->publicadas()->orderByDesc('publicada_en')->get(),
            ]);
    }
}
