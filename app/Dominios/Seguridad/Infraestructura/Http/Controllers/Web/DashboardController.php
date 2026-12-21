<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web;

use App\Dominios\Metricas\Contratos\LecturaTableroDeMercado;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Seguridad\Infraestructura\Http\Presentacion\CascaraPanel;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * `GET /panel/dashboard` (`panel.dashboard`): página de aterrizaje del panel
 * tras el login. Gateada por `seguridad.dashboard.ver`.
 *
 * Middleware `auth:interno` + `rol.activo`: para cuando este controlador se
 * ejecuta, `session('sec_rol_activo_id')` ya es un rol vivo válido de este
 * usuario ({@see ResolverRolActivo} lo garantiza).
 *
 * Adaptador delgado (ADR 0008): la cáscara la resuelve {@see CascaraPanel} y
 * los datos del mercado los entrega el contrato {@see LecturaTableroDeMercado}.
 * De la cola de pendientes solo se muestran los tipos cuya pantalla puede abrir
 * el rol activo: el tablero nunca abre una ventana a lo que el menú no deja ver.
 */
final class DashboardController
{
    private const PERMISO_VER = 'seguridad.dashboard.ver';

    /** Cada tipo de pendiente, su pantalla y el permiso que la abre. */
    private const PENDIENTES = [
        'proveedores' => ['panel.cuentas.proveedores.index', 'proveedores.proveedor.ver'],
        'operadores' => ['panel.cuentas.operadores.index', 'proveedores.operador.ver'],
        'drones' => ['panel.cuentas.drones.index', 'flota.dron.ver'],
        'fotos_de_dron' => ['panel.verificacion.fotos-de-drones.index', 'verificacion.foto_dron.ver'],
        'documentos' => ['panel.verificacion.documentos.index', 'verificacion.documento.ver'],
        'calificaciones' => ['panel.calificaciones.index', 'calificaciones.calificacion.ver'],
        'reclamos' => ['panel.reclamos.index', 'reclamos.reclamo.ver'],
    ];

    public function index(
        Request $request,
        AutorizacionPanelWeb $autorizacion,
        CascaraPanel $cascara,
        LecturaTableroDeMercado $mercado,
    ): View {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        /** @var SecUser $usuario */
        $usuario = $request->user('interno');
        $idRolActivo = (int) $request->session()->get('sec_rol_activo_id');

        $tablero = $mercado->tablero();

        $pendientes = [];
        foreach (self::PENDIENTES as $clave => [$ruta, $permiso]) {
            if ($autorizacion->tienePermiso($request, $permiso)) {
                $pendientes[] = ['clave' => $clave, 'cantidad' => $tablero['pendientes'][$clave] ?? 0, 'ruta' => $ruta];
            }
        }

        return view('seguridad::pages.dashboard', [
            ...$cascara->para($usuario, $idRolActivo),
            'tablero' => $tablero,
            'pendientes' => $pendientes,
            'puedeVerSolicitudes' => $autorizacion->tienePermiso($request, 'solicitudes.solicitud.ver'),
        ]);
    }
}
