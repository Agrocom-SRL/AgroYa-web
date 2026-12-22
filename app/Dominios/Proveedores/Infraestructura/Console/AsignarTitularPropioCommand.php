<?php

namespace App\Dominios\Proveedores\Infraestructura\Console;

use App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use Illuminate\Console\Command;

/**
 * `php artisan proveedores:titular-propio {username}`: asigna la cuenta que
 * administra el proveedor propio (Agrocom) y le da los roles `proveedor` y
 * `operador`, para que registre desde la app a sus operadores y drones. Agrocom
 * existe como proveedor desde el catálogo, pero sin titular (ADR 0028 y 0036):
 * lo asigna el dueño una sola vez. Idempotente.
 *
 * Toda cuenta de proveedor tiene su propia fila de operador (decisión del dueño,
 * 2026-12-22): si el titular todavía no tiene una (ni de este proveedor ni de
 * ningún otro — `usuario_id` es único entre operadores vigentes), este comando
 * se la crea `pendiente`, igual que el registro público o el alta del panel.
 * Si ya la tiene (de este proveedor o de otro), no se toca ni se duplica.
 */
final class AsignarTitularPropioCommand extends Command
{
    protected $signature = 'proveedores:titular-propio {username : Login de la cuenta que administra al proveedor propio}';

    protected $description = 'Asigna la cuenta titular del proveedor propio (Agrocom)';

    public function handle(LecturaCuentas $cuentas, RegistroCuentas $registro, MaquinaEstadosAprobacion $estados): int
    {
        $usuarioId = $cuentas->idPorUsername((string) $this->argument('username'));

        if ($usuarioId === null) {
            $this->error('No existe una cuenta con ese login.');

            return self::FAILURE;
        }

        $propio = Proveedor::query()->where('tipo', TipoProveedor::Propio->value)->first();

        if ($propio === null) {
            $this->error('Todavía no existe el proveedor propio: corre el catálogo (db:seed).');

            return self::FAILURE;
        }

        if (Proveedor::query()->where('usuario_titular_id', $usuarioId)->where('id', '!=', $propio->id)->exists()) {
            $this->error('Esa cuenta ya es titular de otro proveedor.');

            return self::FAILURE;
        }

        $propio->usuario_titular_id = $usuarioId;
        $propio->save();
        $registro->agregarRol($usuarioId, 'proveedor');

        if (! Operador::query()->where('usuario_id', $usuarioId)->exists()) {
            $estados->registrarOperador([
                'proveedor_id' => $propio->id,
                'usuario_id' => $usuarioId,
                'created_by' => $usuarioId,
                'updated_by' => $usuarioId,
            ]);
            $registro->agregarRol($usuarioId, 'operador');
        }

        $this->info("La cuenta «{$this->argument('username')}» es la titular de {$propio->razon_social}.");

        return self::SUCCESS;
    }
}
