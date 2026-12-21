<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web;

use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use Illuminate\Http\RedirectResponse;

/**
 * Fase 5 de la reorganización del panel (ADR 0096): el ítem "Proveedores" desaparece del menú visible
 * y la ficha del proveedor se absorbe en la ficha del operador. Esta redirección maneja:
 *
 * - `GET /panel/cuentas/proveedores/{proveedor}`: redirige a la ficha del operador titular
 *   (si existe y es independiente o el único operador del proveedor).
 * - Responde 301 Moved Permanently para que los marcadores, correos y avisos guardados sigan funcionando.
 *
 * Para operadores vinculados a empresa sin titular explícito, se redirige a la lista de operadores.
 */
final class RedireccionDeProveedorAOperador
{
    public function __invoke(Proveedor $proveedor): RedirectResponse
    {
        // F5: Si el proveedor tiene un operador titular (independiente), redirigir a su ficha.
        if ($proveedor->usuario_titular_id !== null) {
            $operadorTitular = Operador::query()
                ->where('proveedor_id', $proveedor->id)
                ->where('usuario_id', $proveedor->usuario_titular_id)
                ->firstOrFail();

            return redirect()->route('panel.cuentas.operadores.show', $operadorTitular)->setStatusCode(301);
        }

        // Si no tiene titular, redirigir a la lista de operadores.
        return redirect()->route('panel.cuentas.operadores.index')->setStatusCode(301);
    }
}
