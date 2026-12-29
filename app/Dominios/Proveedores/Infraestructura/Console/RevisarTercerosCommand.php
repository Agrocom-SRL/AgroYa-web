<?php

namespace App\Dominios\Proveedores\Infraestructura\Console;

use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use Illuminate\Console\Command;

/**
 * Lista los proveedores `tercero` que quedaron (ADR 0115) para que la oficina decida. Solo lee.
 */
final class RevisarTercerosCommand extends Command
{
    protected $signature = 'proveedores:revisar-terceros';

    protected $description = 'Lista los proveedores con varios operadores (o sin un operador claro) que no se convirtieron (solo lectura)';

    public function handle(): int
    {
        $terceros = Proveedor::query()->where('tipo', TipoProveedor::Tercero->value)->orderBy('id')->get();

        foreach ($terceros as $proveedor) {
            $operadores = Operador::query()->where('proveedor_id', $proveedor->id)->orderBy('id')->pluck('id');
            $this->line("Proveedor #{$proveedor->id} «{$proveedor->nombre}»: {$operadores->count()} operadores (#{$operadores->implode(', #')}).");
        }

        $this->info("Por revisar: {$terceros->count()}.");

        return self::SUCCESS;
    }
}
