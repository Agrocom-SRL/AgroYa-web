<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web;

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Solicitudes\Contratos\LecturaMapaDeSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\GrupoDelMapa;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\FiltrosDelMapaRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Mapa del panel (`GET /panel/mapa` y `GET /panel/mapa/datos`): las solicitudes publicadas como puntos en el centroide de
 * su terreno, con filtros. Gateado por `solicitudes.solicitud.ver`, verificado DENTRO del controlador contra el rol activo
 * (invariante 10). Nada de esto se expone en `/api`.
 */
final class MapaController
{
    /** Tope de puntos por respuesta; si hay más, `meta.truncado` lo avisa y se afina con filtros o el área visible. */
    public const LIMITE = 1000;

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, LecturaMapaDeSolicitudes $lectura, LecturaUbicaciones $ubicaciones): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, FiltrosDelMapaRequest::PERMISO), 403);

        return view('solicitudes::pages.solicitudes.mapa', [
            ...$this->autorizacion->cascara($request),
            'catalogo' => $ubicaciones->catalogo(),
            'municipios' => $lectura->municipios(),
            'grupos' => GrupoDelMapa::cases(),
            'gruposPorDefecto' => array_map(static fn (GrupoDelMapa $grupo): string => $grupo->value, GrupoDelMapa::porDefecto()),
            'limite' => self::LIMITE,
        ]);
    }

    public function datos(FiltrosDelMapaRequest $request, LecturaMapaDeSolicitudes $lectura, LecturaUbicaciones $ubicaciones): JsonResponse
    {
        $resultado = $lectura->puntos($request->filtro(), self::LIMITE);

        $departamentos = [];
        $provincias = [];
        foreach ($ubicaciones->catalogo() as $departamento) {
            $departamentos[$departamento['codigo']] = $departamento['nombre'];
            foreach ($departamento['provincias'] as $provincia) {
                $provincias[$provincia['codigo']] = $provincia['nombre'];
            }
        }

        $features = array_map(static function (array $punto) use ($departamentos, $provincias): array {
            $estado = EstadoSolicitud::from($punto['estado']);

            return [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [$punto['longitud'], $punto['latitud']]],
                'properties' => [
                    'id' => $punto['id'],
                    'titulo' => $punto['terreno'],
                    'cliente' => $punto['cliente'],
                    'municipio' => $punto['municipio'],
                    'provincia' => $punto['provincia_codigo'] === null ? null : ($provincias[$punto['provincia_codigo']] ?? null),
                    'departamento' => $punto['departamento_codigo'] === null ? null : ($departamentos[$punto['departamento_codigo']] ?? null),
                    'estado' => __('solicitudes.estado.'.$estado->value),
                    'grupo' => GrupoDelMapa::deEstado($estado)?->value,
                    'hectareas' => number_format((float) $punto['hectareas'], 2, ',', '.'),
                    'fecha' => $punto['fecha'] === null ? null : Carbon::parse($punto['fecha'])->format('d/m/Y'),
                    'url' => route('panel.solicitudes.show', $punto['id']),
                    'google_maps' => 'https://www.google.com/maps/search/?api=1&query='.number_format($punto['latitud'], 7, '.', '').','.number_format($punto['longitud'], 7, '.', ''),
                ],
            ];
        }, $resultado['puntos']);

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => ['cantidad' => count($features), 'limite' => self::LIMITE, 'truncado' => $resultado['truncado']],
        ]);
    }
}
