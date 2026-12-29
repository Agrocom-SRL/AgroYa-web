<?php

namespace App\Dominios\Solicitudes\Infraestructura\Console;

use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Console\Command;

/** Clientes sin persona registrada: su nombre puede no ser el de una persona y lo revisa la oficina (ADR 0115). */
final class RevisarNombresDeClientesCommand extends Command
{
    protected $signature = 'clientes:revisar-nombres';

    protected $description = 'Lista los clientes sin persona registrada, cuyo nombre hay que revisar (solo lectura)';

    public function handle(LecturaCuentas $cuentas): int
    {
        $clientes = Cliente::query()->orderBy('id')->get();
        $deCuentas = $cuentas->porIds($clientes->pluck('usuario_id')->filter()->all());
        $sin = $clientes->filter(fn (Cliente $c): bool => ($deCuentas[$c->usuario_id] ?? null)?->personaId === null);

        foreach ($sin as $cliente) {
            $this->line("Cliente #{$cliente->id} «{$cliente->nombre}»: sin persona registrada.");
        }

        $this->info("Nombres por revisar: {$sin->count()}.");

        return self::SUCCESS;
    }
}
