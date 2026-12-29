<?php

namespace App\Dominios\Proveedores\Infraestructura\Console;

use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use Illuminate\Console\Command;

/**
 * Lista los proveedores `tercero` que quedaron (ADR 0115) para que la oficina decida. Solo lee.
 */
final class RevisarTercerosCommand extends Command
{
    protected $signature = 'proveedores:revisar-terceros';

    protected $description = 'Lista los proveedores con varios operadores (o sin un operador claro) que no se convirtieron, y los que no tienen persona (solo lectura)';

    public function handle(LecturaCuentas $cuentas): int
    {
        $terceros = Proveedor::query()->where('tipo', TipoProveedor::Tercero->value)->orderBy('id')->get();

        foreach ($terceros as $proveedor) {
            $operadores = Operador::query()->where('proveedor_id', $proveedor->id)->orderBy('id')->pluck('id');
            $this->line("Proveedor #{$proveedor->id} «{$proveedor->nombre}»: {$operadores->count()} operadores (#{$operadores->implode(', #')}).");
        }

        $this->info("Por revisar: {$terceros->count()}.");

        $this->listarSinPersona($cuentas);

        return self::SUCCESS;
    }

    /** Sin persona en la cuenta, el nombre de la ficha puede no ser el de una persona: lo revisa la oficina. */
    private function listarSinPersona(LecturaCuentas $cuentas): void
    {
        $proveedores = Proveedor::query()->where('tipo', '!=', TipoProveedor::Propio->value)->orderBy('id')->get();
        $titulares = $cuentas->porIds($proveedores->pluck('usuario_titular_id')->filter()->all());
        $sin = $proveedores->filter(fn (Proveedor $p): bool => ($titulares[$p->usuario_titular_id] ?? null)?->personaId === null);

        foreach ($sin as $proveedor) {
            $this->line("Proveedor #{$proveedor->id} «{$proveedor->nombre}»: sin persona registrada.");
        }

        $this->info("Nombres por revisar: {$sin->count()}.");
    }
}
