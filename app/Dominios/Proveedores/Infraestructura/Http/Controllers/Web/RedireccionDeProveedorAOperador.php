<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web;

use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use Illuminate\Http\RedirectResponse;

/**
 * `GET /panel/cuentas/proveedores/{proveedor}` (fase 5 de la reorganización del panel, ADR 0096,
 * `docs/diseno/reorganizacion-panel.md` §5): el ítem "Proveedores" ya no existe como concepto
 * visible y su ficha se absorbe en la de Operadores. Responde `301 Moved Permanently` para que los
 * marcadores, los correos y los avisos guardados con la URL vieja sigan funcionando:
 *
 * - Si el proveedor tiene un operador titular (independiente) o, siendo una empresa (tercero), al
 *   menos un operador vinculado, redirige a la ficha de ese operador (el titular, o el primero
 *   registrado, como encargado visible).
 * - Si no hay ningún operador a quien redirigir (por ejemplo, una empresa recién dada de alta por
 *   la oficina y todavía sin operador cargado), redirige a la cola de Operadores filtrada por esa
 *   empresa (`?proveedor=`), que la lista en cuanto exista.
 */
final class RedireccionDeProveedorAOperador
{
    public function __invoke(Proveedor $proveedor): RedirectResponse
    {
        $operador = $this->operadorDestino($proveedor);

        if ($operador !== null) {
            return redirect()->route('panel.cuentas.operadores.show', $operador)->setStatusCode(301);
        }

        return redirect()->route('panel.cuentas.operadores.index', ['proveedor' => $proveedor->id])->setStatusCode(301);
    }

    private function operadorDestino(Proveedor $proveedor): ?Operador
    {
        if ($proveedor->usuario_titular_id !== null) {
            $titular = Operador::query()
                ->where('proveedor_id', $proveedor->id)
                ->where('usuario_id', $proveedor->usuario_titular_id)
                ->first();

            if ($titular !== null) {
                return $titular;
            }
        }

        // Empresa (tercero) sin titular propio: el primer operador vinculado hace de encargado visible.
        return Operador::query()
            ->where('proveedor_id', $proveedor->id)
            ->orderBy('id')
            ->first();
    }
}
