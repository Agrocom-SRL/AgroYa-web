<?php

namespace App\Dominios\Indicadores\Contratos;

use Illuminate\Http\Request;

/** El acceso desde Cuentas a la página de la cuenta en Mercado › Calificaciones: solo el enlace, nunca el nivel. */
interface EnlaceACalificacion
{
    /**
     * Solo trae las cuentas cuya página puede abrir quien pregunta: con permiso, con usuario y con indicador.
     *
     * @param  'cliente'|'operador'  $tipo
     * @param  list<?int>  $usuarioIds
     * @param  string  $origen  cómo se nombra la pantalla a la que «Volver» regresa.
     * @return array<int, string> URL por usuario.
     */
    public function para(Request $request, string $tipo, array $usuarioIds, string $origen): array;
}
