<?php

namespace App\Dominios\Indicadores\Infraestructura\Http;

use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\PendientesDeModeracion;
use App\Dominios\Indicadores\Contratos\PestanasDeConducta;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\Request;

final class Pestanas implements PestanasDeConducta
{
    /** Permiso para ver las cuentas de cada tipo: el mismo de su listado en Cuentas. */
    public const PERMISO_POR_TIPO = [
        'cliente' => 'solicitudes.cliente.ver',
        'operador' => 'proveedores.operador.ver',
    ];

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly IndicadoresDeCuentas $indicadores,
        private readonly PendientesDeModeracion $pendientes,
    ) {}

    /** @return list<string> */
    public function tipos(Request $request): array
    {
        // A la sección se entra con sus permisos; los de cliente u operador solo deciden qué cuentas se ven en ella.
        if (! $this->autorizacion->tienePermiso($request, 'calificaciones.calificacion.ver')
            && ! $this->autorizacion->tienePermiso($request, 'calificaciones.sancion.ver')) {
            return [];
        }

        return array_keys(array_filter(self::PERMISO_POR_TIPO, fn (string $permiso): bool => $this->autorizacion->tienePermiso($request, $permiso)));
    }

    public function para(Request $request, string $activa): array
    {
        $pestanas = [];
        $agregar = function (string $id, string $ruta, int $cantidad) use (&$pestanas, $activa): void {
            $pestanas[] = [
                'id' => $id,
                'label' => __('indicadores.pestanas.'.$id).($cantidad > 0 ? " ({$cantidad})" : ''),
                'url' => route($ruta),
                'active' => $id === $activa,
            ];
        };

        $tipos = $this->tipos($request);
        if ($tipos !== []) {
            $agregar('usuarios', 'panel.calificaciones.usuarios', $this->indicadores->porAtender($tipos));
        }
        if ($this->autorizacion->tienePermiso($request, 'calificaciones.calificacion.ver')) {
            $agregar('calificaciones', 'panel.calificaciones.index', $this->pendientes->porModerar());
        }
        if ($this->autorizacion->tienePermiso($request, 'calificaciones.sancion.ver')) {
            $agregar('penalizaciones', 'panel.calificaciones.penalizaciones', $this->pendientes->porResolver());
        }

        return $pestanas;
    }
}
