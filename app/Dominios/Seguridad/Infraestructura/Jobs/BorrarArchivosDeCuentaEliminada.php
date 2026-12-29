<?php

namespace App\Dominios\Seguridad\Infraestructura\Jobs;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Seguridad\Contratos\Eventos\EliminacionDeCuentaFallida;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Borra del disco los archivos de una cuenta ya eliminada. Lleva solo rutas, sin nombres ni datos de la persona. */
final class BorrarArchivosDeCuentaEliminada implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** @param  list<array{0: string, 1: ?string}>  $archivos  ruta y disco. */
    public function __construct(public readonly int $usuarioId, public readonly array $archivos) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 21600];
    }

    public function handle(AlmacenDeMedios $almacen): void
    {
        foreach ($this->archivos as [$ruta, $disco]) {
            $almacen->borrarOFallar($ruta, $disco);
        }
    }

    public function failed(): void
    {
        $eliminacion = DB::table('sec_eliminaciones')->where('usuario_id', $this->usuarioId)->max('id');

        if ($eliminacion !== null) {
            event(new EliminacionDeCuentaFallida((int) $eliminacion));
        }
    }
}
