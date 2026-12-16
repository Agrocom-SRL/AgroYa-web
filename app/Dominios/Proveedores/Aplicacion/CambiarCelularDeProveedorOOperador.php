<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\CambioDeCelular;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * La oficina carga o corrige el celular con el que el titular de un proveedor o un operador entra a su app (ADR 0082,
 * enmienda del 2026-12-16). El de la cuenta lo cambia Seguridad ({@see CambioDeCelular}: queda sin verificar y se
 * cierran sus sesiones); en un proveedor, el teléfono de su ficha se iguala al de la cuenta del titular. Quién puede
 * hacerlo lo verifica el controlador.
 */
final class CambiarCelularDeProveedorOOperador
{
    public function __construct(private readonly CambioDeCelular $celular) {}

    /**
     * @return bool `false` si la cuenta ya tenía ese celular.
     *
     * @throws CuentaYaRegistrada si otra cuenta de proveedor ya tiene ese celular.
     * @throws InvalidArgumentException si el proveedor no tiene cuenta de titular.
     */
    public function deProveedor(int $proveedorId, string $telefono): bool
    {
        return DB::transaction(function () use ($proveedorId, $telefono): bool {
            $proveedor = Proveedor::query()->lockForUpdate()->findOrFail($proveedorId);
            $titular = $proveedor->usuario_titular_id ?? throw new InvalidArgumentException('El proveedor no tiene cuenta de titular.');

            $cambio = $this->celular->cambiar($titular, TipoCuenta::Proveedor, $telefono);

            $normalizado = ReglasDeContacto::telefono($telefono);

            if ($proveedor->telefono !== $normalizado) {
                $proveedor->telefono = $normalizado;
                $proveedor->save();
            }

            return $cambio;
        });
    }

    /**
     * @return bool `false` si la cuenta ya tenía ese celular.
     *
     * @throws CuentaYaRegistrada si otra cuenta de proveedor ya tiene ese celular.
     */
    public function deOperador(int $operadorId, string $telefono): bool
    {
        return DB::transaction(function () use ($operadorId, $telefono): bool {
            $operador = Operador::query()->findOrFail($operadorId);

            $cambio = $this->celular->cambiar($operador->usuario_id, TipoCuenta::Proveedor, $telefono);

            // El independiente es titular y operador con la misma cuenta: su ficha de proveedor sigue al celular.
            $normalizado = ReglasDeContacto::telefono($telefono);
            Proveedor::query()
                ->where('usuario_titular_id', $operador->usuario_id)
                ->where(fn ($consulta) => $consulta->whereNull('telefono')->orWhere('telefono', '!=', $normalizado))
                ->get()
                ->each(function (Proveedor $proveedor) use ($normalizado): void {
                    $proveedor->telefono = $normalizado;
                    $proveedor->save();
                });

            return $cambio;
        });
    }
}
