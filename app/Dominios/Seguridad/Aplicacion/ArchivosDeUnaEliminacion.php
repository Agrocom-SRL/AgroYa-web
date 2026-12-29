<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Seguridad\Infraestructura\Jobs\BorrarArchivosDeCuentaEliminada;
use Closure;

/**
 * La única regla de los archivos de una eliminación (ADR 0116): no se toca el disco hasta que la base confirma, y lo que
 * haya que borrar queda encolado en la misma transacción. Se llama dentro de la transacción que anonimiza.
 */
final class ArchivosDeUnaEliminacion
{
    public static function alConfirmar(int $usuarioId, Closure $anonimizar): void
    {
        $archivos = AlmacenDeMedios::aplazandoBorrados($anonimizar);

        if ($archivos === []) {
            return;
        }

        $envio = BorrarArchivosDeCuentaEliminada::dispatch($usuarioId, $archivos);

        // La cola en base de datos guarda el trabajo con la transacción; sin cola correría antes de confirmar.
        if (config('queue.default') === 'sync') {
            $envio->afterCommit();
        }
    }
}
