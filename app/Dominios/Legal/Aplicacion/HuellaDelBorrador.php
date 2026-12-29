<?php

namespace App\Dominios\Legal\Aplicacion;

use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;

/**
 * Identifica lo que se abrió en el editor: el borrador y su contenido o, si no hay borrador, la
 * versión vigente de la que se parte. Se compara con la fila del documento bloqueada.
 */
final class HuellaDelBorrador
{
    /** `$bloqueando` dentro de la transacción: lee lo último confirmado, no la foto de la transacción. */
    public static function de(LegDocumento $documento, bool $bloqueando = false): string
    {
        $version = $documento->versiones()->borradores()->latest('id')->when($bloqueando, fn ($q) => $q->lockForUpdate())->first()
            ?? $documento->versiones()->publicadas()->latest('publicada_en')->latest('id')->when($bloqueando, fn ($q) => $q->lockForUpdate())->first();

        return hash('sha256', (string) json_encode(
            $version === null ? null : [$version->id, $version->publicada_en === null, $version->contenido],
        ));
    }
}
