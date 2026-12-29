<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Seguridad\Contratos\CuentasPorContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;

final class CuentasPorContactoEloquent implements CuentasPorContacto
{
    public function normalizarCelular(string $crudo): ?string
    {
        return NumeroDeTelefono::normalizar($crudo);
    }

    public function idsDeAppPorContacto(?string $correo, ?string $celular): array
    {
        if ($correo === null && $celular === null) {
            return [];
        }

        return SecUser::query()
            ->whereIn('tipo_cuenta', [TipoCuenta::Cliente->value, TipoCuenta::Proveedor->value])
            ->where(function ($consulta) use ($correo, $celular): void {
                if ($correo !== null) {
                    $consulta->orWhere('email', $correo);
                }
                if ($celular !== null) {
                    $consulta->orWhere('telefono', $celular);
                }
            })
            ->orderBy('id')
            ->limit(5)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
