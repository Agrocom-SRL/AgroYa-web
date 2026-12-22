<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Aplicacion\ResolverProveedorMapa;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Solicitudes\Contratos\LecturaMapaDeSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Dominio\ColorDeCliente;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Inicio › Mapas (`GET /panel/inicio/mapa` y `GET /panel/inicio/mapa/datos`, ADR 0080): el mapa general con las
 * solicitudes y las propiedades de todos los clientes. Gateado por `solicitudes.solicitud.ver`, verificado DENTRO del
 * controlador. Nada de esto se expone en `/api`.
 */
final class InicioMapaController
{
    public const PERMISO = 'solicitudes.solicitud.ver';

    /** Tope de puntos por tipo; si hay más, `meta.truncado` lo avisa. */
    public const LIMITE = 2000;

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, ResolverProveedorMapa $proveedorMapa): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO), 403);

        // Con llave, Google; sin llave, Leaflet + Esri y un aviso (ADR 0080).
        $mapa = $proveedorMapa->ejecutar();

        return view('solicitudes::pages.inicio.mapa', [
            ...$this->autorizacion->cascara($request),
            'proveedor' => $mapa['proveedor'],
            'googleMapsApiKey' => $mapa['googleMapsApiKey'],
            'estados' => array_values(array_filter(EstadoSolicitud::cases(), static fn (EstadoSolicitud $estado): bool => $estado !== EstadoSolicitud::Borrador)),
            'puedeConfigurar' => $this->autorizacion->tienePermiso($request, 'seguridad.configuracion.ver'),
        ]);
    }

    public function datos(Request $request, LecturaMapaDeSolicitudes $lectura, LecturaUbicaciones $ubicaciones): JsonResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO), 403);

        $departamentos = [];
        $provincias = [];
        foreach ($ubicaciones->catalogo() as $departamento) {
            $departamentos[$departamento['codigo']] = $departamento['nombre'];
            foreach ($departamento['provincias'] as $provincia) {
                $provincias[$provincia['codigo']] = $provincia['nombre'];
            }
        }

        $ubicacion = static fn (?string $municipio, ?string $provincia, ?string $departamento): ?string => implode(', ', array_filter([
            $municipio,
            $provincia === null ? null : ($provincias[$provincia] ?? null),
            $departamento === null ? null : ($departamentos[$departamento] ?? null),
        ])) ?: null;

        $solicitudes = $lectura->solicitudes(self::LIMITE);
        $propiedades = $lectura->propiedades(self::LIMITE);

        $features = array_map(static function (array $punto) use ($ubicacion): array {
            $estado = EstadoSolicitud::from($punto['estado']);
            $tono = $estado->tonoDelMapa();

            // Si es "Abierta" y urgente, usa el tono de alerta (warning) en lugar de accent
            if ($estado === EstadoSolicitud::Abierta && $punto['urgente']) {
                $tono = 'warning';
            }

            return [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [$punto['longitud'], $punto['latitud']]],
                'properties' => [
                    'tipo' => 'solicitud',
                    'id' => $punto['id'],
                    'cliente_id' => $punto['cliente_id'],
                    'propiedad' => $punto['terreno'],
                    'cliente' => $punto['cliente'],
                    'cultivo' => $punto['cultivo'],
                    'ubicacion' => $ubicacion($punto['municipio'], $punto['provincia_codigo'], $punto['departamento_codigo']),
                    'estado_codigo' => $estado->value,
                    'estado' => __('solicitudes.estado.'.$estado->value),
                    'tono' => $tono,
                    'hectareas' => number_format((float) $punto['hectareas'], 2, ',', '.'),
                    'monto' => $punto['monto'] === null ? null : 'Bs '.number_format((float) $punto['monto'], 0, ',', '.'),
                    'precio_ha' => $punto['precio_ha'] === null ? null : 'Bs '.number_format((float) $punto['precio_ha'], 2, ',', '.'),
                    'fecha_limite' => $punto['fecha_limite'] === null ? null : Carbon::parse($punto['fecha_limite'])->format('d/m/Y'),
                    'fecha_limite_urgente' => $punto['fecha_limite'] !== null && Carbon::parse($punto['fecha_limite'])->startOfDay()->lte(Carbon::today()),
                    'url' => route('panel.solicitudes.show', $punto['id']),
                ],
            ];
        }, $solicitudes['puntos']);

        foreach ($propiedades['puntos'] as $propiedad) {
            $features[] = [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [$propiedad['longitud'], $propiedad['latitud']]],
                'properties' => [
                    'tipo' => 'propiedad',
                    'id' => $propiedad['id'],
                    'cliente_id' => $propiedad['cliente_id'],
                    'color_cliente' => ColorDeCliente::de($propiedad['cliente_id']),
                    'propiedad' => $propiedad['nombre'],
                    'cliente' => $propiedad['cliente'],
                    'cultivo' => $propiedad['cultivo'],
                    'ubicacion' => $ubicacion($propiedad['municipio'], $propiedad['provincia_codigo'], $propiedad['departamento_codigo']),
                    'hectareas' => $propiedad['hectareas'] === null ? null : number_format((float) $propiedad['hectareas'], 2, ',', '.'),
                    'solicitudes' => $propiedad['solicitudes'],
                    'url' => route('panel.cuentas.clientes.show', $propiedad['cliente_id']),
                ],
            ];
        }

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => [
                'solicitudes' => count($solicitudes['puntos']),
                'propiedades' => count($propiedades['puntos']),
                'limite' => self::LIMITE,
                'truncado' => $solicitudes['truncado'] || $propiedades['truncado'],
            ],
        ]);
    }
}
