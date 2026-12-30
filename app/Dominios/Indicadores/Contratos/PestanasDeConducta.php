<?php

namespace App\Dominios\Indicadores\Contratos;

use Illuminate\Http\Request;

/** Las pestañas de Mercado › Calificaciones: cada una se ofrece solo con su permiso. */
interface PestanasDeConducta
{
    /**
     * @param  'usuarios'|'calificaciones'|'penalizaciones'  $activa
     * @return list<array{id: string, label: string, url: string, active: bool}>
     */
    public function para(Request $request, string $activa): array;
}
