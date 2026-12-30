<?php

namespace App\Dominios\Indicadores\Contratos;

use Illuminate\Support\Facades\DB;

/** Recalcula tras el commit; un fallo del indicador nunca tumba la operación del negocio. */
final class RefrescoAlGuardar
{
    /** @param  \Closure(IndicadoresDeCuentas): void  $accion */
    public static function despues(\Closure $accion): void
    {
        DB::afterCommit(static function () use ($accion): void {
            rescue(static fn () => $accion(app(IndicadoresDeCuentas::class)));
        });
    }
}
