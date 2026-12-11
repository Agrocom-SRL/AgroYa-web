<?php

namespace App\Dominios\Solicitudes\Infraestructura\Console;

use App\Dominios\Solicitudes\Aplicacion\RecordarDocumentosDeClientes;
use Illuminate\Console\Command;

/**
 * `php artisan solicitudes:recordar-documentos`: recuerda subir su selfie y su documento a los clientes que la oficina aprobó sin ellos
 * (ADR 0066). Se programa una vez al día; cada cliente recibe un aviso cada pocos días (config `cuentas`) y deja de recibirlos al subir
 * todo. Idempotente: correrlo dos veces el mismo día no repite avisos.
 */
final class RecordarDocumentosDeClientesCommand extends Command
{
    protected $signature = 'solicitudes:recordar-documentos';

    protected $description = 'Recuerda subir sus documentos a los clientes aprobados por la oficina sin ellos';

    public function handle(RecordarDocumentosDeClientes $recordar): int
    {
        $this->info(sprintf('Recordatorios a clientes: %d.', $recordar->ejecutar()));

        return self::SUCCESS;
    }
}
