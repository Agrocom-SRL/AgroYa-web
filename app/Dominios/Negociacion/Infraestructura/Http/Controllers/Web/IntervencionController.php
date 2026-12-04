<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Web;

use App\Dominios\Negociacion\Aplicacion\IntervenirNegociacion;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\CerrarNegociacionRequest;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\RedirectResponse;

/**
 * Lo que el panel hace sobre la negociación de una solicitud (adaptador delgado,
 * ADR 0008): cerrar con motivo la negociación de un proveedor
 * (`solicitudes.solicitud.intervenir`). El permiso se verifica contra el ROL ACTIVO
 * (invariante 10); la lectura de la negociación vive en la ficha de la solicitud.
 */
final class IntervencionController
{
    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    /** `POST /panel/solicitudes/{solicitud}/proveedores/{proveedor}/cerrar-negociacion`. */
    public function cerrar(CerrarNegociacionRequest $request, int $solicitud, int $proveedor, IntervenirNegociacion $intervenir): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, 'solicitudes.solicitud.intervenir'), 403);

        $volver = redirect()->route('panel.solicitudes.show', $solicitud);

        try {
            $intervenir->cerrar($solicitud, $proveedor, (string) $request->validated('motivo'));
        } catch (NegociacionInvalida $excepcion) {
            return $volver->withErrors(['intervencion' => $excepcion->getMessage()]);
        }

        return $volver->with('estado', __('negociacion.panel.negociacion_cerrada'));
    }
}
