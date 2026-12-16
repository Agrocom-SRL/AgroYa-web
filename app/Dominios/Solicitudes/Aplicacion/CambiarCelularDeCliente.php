<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Seguridad\Contratos\CambioDeCelular;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Support\Facades\DB;

/**
 * La oficina carga o corrige el celular con el que un cliente entra a su app (ADR 0082, enmienda del 2026-12-16).
 * El de la cuenta lo cambia Seguridad ({@see CambioDeCelular}: queda sin verificar y se cierran sus sesiones); el
 * teléfono de la ficha del cliente se iguala al de la cuenta. Quién puede hacerlo lo verifica el controlador.
 */
final class CambiarCelularDeCliente
{
    public function __construct(private readonly CambioDeCelular $celular) {}

    /**
     * @return bool `false` si la cuenta ya tenía ese celular.
     *
     * @throws CuentaYaRegistrada si otra cuenta de cliente ya tiene ese celular.
     */
    public function ejecutar(int $clienteId, string $telefono): bool
    {
        return DB::transaction(function () use ($clienteId, $telefono): bool {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($clienteId);

            $cambio = $this->celular->cambiar($cliente->usuario_id, TipoCuenta::Cliente, $telefono);

            $normalizado = ReglasDeContacto::telefono($telefono);

            if ($cliente->telefono !== $normalizado) {
                $cliente->telefono = $normalizado;
                $cliente->save();
            }

            return $cambio;
        });
    }
}
