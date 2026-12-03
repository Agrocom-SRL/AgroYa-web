<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web;

use App\Dominios\Seguridad\Aplicacion\GuardarDatosSitio;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\ActualizarDatosSitioRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * `GET|POST /panel/datos-empresa` (Sistema › Datos de la empresa): los datos
 * públicos que muestran el sitio web, el pie, las páginas legales, soporte y
 * eliminación de cuenta. `ver` abre la pantalla; `editar` (reservado al
 * administrador) guarda. Adaptador delgado (ADR 0008).
 */
final class DatosEmpresaController
{
    private const PERMISO_VER = 'seguridad.datos_empresa.ver';

    private const PERMISO_EDITAR = 'seguridad.datos_empresa.editar';

    public function index(Request $request, AutorizacionPanelWeb $autorizacion): View
    {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        return view('seguridad::pages.datos-empresa.edit', array_merge(
            $autorizacion->cascara($request),
            [
                'datos' => SecDatosSitio::query()->first(),
                'puedeEditar' => $autorizacion->tienePermiso($request, self::PERMISO_EDITAR),
            ],
        ));
    }

    public function actualizar(
        ActualizarDatosSitioRequest $request,
        AutorizacionPanelWeb $autorizacion,
        GuardarDatosSitio $guardar,
    ): RedirectResponse {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_EDITAR), 403);

        $guardar->ejecutar($request->safe()->only(SecDatosSitio::CAMPOS));

        return redirect()
            ->route('panel.datos-empresa.index')
            ->with('estado', __('datos_empresa.guardado'));
    }
}
