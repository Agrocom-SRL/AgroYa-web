<?php

namespace App\Dominios\Proveedores\Infraestructura\Console;

use App\Dominios\Proveedores\Aplicacion\RecordarDocumentosDeOperadores;
use Illuminate\Console\Command;

/**
 * `php artisan proveedores:recordar-documentos`: recuerda subir sus documentos a los operadores que la oficina aprobó sin ellos
 * (ADR 0066). Se programa una vez al día; cada operador recibe un aviso cada pocos días (config `cuentas`) y deja de recibirlos al subir
 * todo. Idempotente: correrlo dos veces el mismo día no repite avisos.
 */
final class RecordarDocumentosDeOperadoresCommand extends Command
{
    protected $signature = 'proveedores:recordar-documentos';

    protected $description = 'Recuerda subir sus documentos a los operadores aprobados por la oficina sin ellos';

    public function handle(RecordarDocumentosDeOperadores $recordar): int
    {
        $this->info(sprintf('Recordatorios a operadores: %d.', $recordar->ejecutar()));

        return self::SUCCESS;
    }
}
