<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Seguridad\Contratos\CuentasDeRevisionDeTiendas;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecCuentaRevision;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;

final class CuentasDeRevisionDeTiendasEloquent implements CuentasDeRevisionDeTiendas
{
    public function incluye(int $usuarioId): bool
    {
        $usuario = SecUser::query()->find($usuarioId);

        if ($usuario === null || $usuario->email === null) {
            return false;
        }

        return SecCuentaRevision::query()
            ->where('correo', mb_strtolower(trim($usuario->email)))
            ->where('app', $usuario->tipo_cuenta === TipoCuenta::Cliente ? 'cliente' : 'proveedor')
            ->exists();
    }
}
