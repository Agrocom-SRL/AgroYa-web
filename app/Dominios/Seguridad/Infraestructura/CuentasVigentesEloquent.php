<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Seguridad\Contratos\CuentaNoVigente;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use Illuminate\Support\Facades\DB;

final class CuentasVigentesEloquent implements CuentasVigentes
{
    public function bloquear(array $usuarioIds): void
    {
        $ids = array_values(array_unique($usuarioIds));
        sort($ids);

        $estados = DB::table('sec_usuarios')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('state');

        if ($estados->count() !== count($ids) || $estados->contains(fn (mixed $estado): bool => ! (bool) $estado)) {
            throw new CuentaNoVigente;
        }
    }
}
