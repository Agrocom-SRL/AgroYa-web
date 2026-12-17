<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\CambioDeCorreo;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use InvalidArgumentException;

/**
 * La oficina carga o corrige el correo con el que el titular de un proveedor o un operador entra a su app (acompaña al
 * ADR 0089: acceso solo con el código por correo). El de la cuenta lo cambia Seguridad ({@see CambioDeCorreo}: queda
 * sin verificar y se cierran sus sesiones). Quién puede hacerlo lo verifica el controlador.
 */
final class CambiarCorreoDeProveedorOOperador
{
    public function __construct(private readonly CambioDeCorreo $correo) {}

    /**
     * @return bool `false` si la cuenta ya tenía ese correo.
     *
     * @throws CuentaYaRegistrada si otra cuenta de proveedor ya tiene ese correo.
     * @throws InvalidArgumentException si el proveedor no tiene cuenta de titular.
     */
    public function deProveedor(int $proveedorId, string $correo): bool
    {
        $proveedor = Proveedor::query()->findOrFail($proveedorId);
        $titular = $proveedor->usuario_titular_id ?? throw new InvalidArgumentException('El proveedor no tiene cuenta de titular.');

        return $this->correo->cambiar($titular, TipoCuenta::Proveedor, $correo);
    }

    /**
     * @return bool `false` si la cuenta ya tenía ese correo.
     *
     * @throws CuentaYaRegistrada si otra cuenta de proveedor ya tiene ese correo.
     */
    public function deOperador(int $operadorId, string $correo): bool
    {
        $operador = Operador::query()->findOrFail($operadorId);

        return $this->correo->cambiar($operador->usuario_id, TipoCuenta::Proveedor, $correo);
    }
}
