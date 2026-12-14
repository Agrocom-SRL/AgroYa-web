<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Seguridad\Aplicacion\InformeCuentasSinTelefono;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * `GET /panel/informe-cuentas-sin-telefono` (P1 del ADR 0082): informe de solo lectura de las cuentas de las apps
 * que impedirían encender la entrada por celular. Sin acciones de edición. Se reutiliza el permiso
 * `seguridad.configuracion.ver` (quien ve la configuración del sistema decide cuándo se enciende el interruptor),
 * verificado DENTRO del controlador contra el rol activo.
 */
final class InformeCuentasSinTelefonoController
{
    private const PERMISO = 'seguridad.configuracion.ver';

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, InformeCuentasSinTelefono $informe): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO), 403);

        $problema = $request->filled('problema') ? TextoDeFiltro::de($request, 'problema') : null;
        if (! in_array($problema, InformeCuentasSinTelefono::PROBLEMAS, true)) {
            $problema = null;
        }

        $busqueda = $request->filled('q') ? TextoDeFiltro::de($request, 'q') : null;

        return view('seguridad::pages.informe-cuentas-sin-telefono.index', [
            ...$this->autorizacion->cascara($request),
            ...$informe->ejecutar($problema, busqueda: $busqueda),
            'problema' => $problema,
            'busqueda' => $busqueda,
        ]);
    }
}
