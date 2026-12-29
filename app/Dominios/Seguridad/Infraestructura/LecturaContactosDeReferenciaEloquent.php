<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Seguridad\Contratos\LecturaContactosDeReferencia;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecContactoReferencia;

final class LecturaContactosDeReferenciaEloquent implements LecturaContactosDeReferencia
{
    public function deCuentas(array $usuarioIds): array
    {
        $porCuenta = [];

        foreach (SecContactoReferencia::query()->whereIn('usuario_id', $usuarioIds)->orderBy('id')->get() as $contacto) {
            $porCuenta[$contacto->usuario_id][] = ['nombre' => $contacto->nombre, 'telefono' => $contacto->telefono];
        }

        return $porCuenta;
    }
}
