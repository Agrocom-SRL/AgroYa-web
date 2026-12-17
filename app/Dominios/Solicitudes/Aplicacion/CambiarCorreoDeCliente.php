<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Seguridad\Contratos\CambioDeCorreo;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;

/**
 * La oficina carga o corrige el correo con el que un cliente entra a su app (acompaña al ADR 0089: acceso solo con el
 * código por correo). El de la cuenta lo cambia Seguridad ({@see CambioDeCorreo}: queda sin verificar y se cierran sus
 * sesiones). Quién puede hacerlo lo verifica el controlador.
 */
final class CambiarCorreoDeCliente
{
    public function __construct(private readonly CambioDeCorreo $correo) {}

    /**
     * @return bool `false` si la cuenta ya tenía ese correo.
     *
     * @throws CuentaYaRegistrada si otra cuenta de cliente ya tiene ese correo.
     */
    public function ejecutar(int $clienteId, string $correo): bool
    {
        $cliente = Cliente::query()->findOrFail($clienteId);

        return $this->correo->cambiar($cliente->usuario_id, TipoCuenta::Cliente, $correo);
    }
}
