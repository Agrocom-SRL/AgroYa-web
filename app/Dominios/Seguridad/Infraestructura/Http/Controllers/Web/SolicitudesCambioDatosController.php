<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Seguridad\Aplicacion\ColaDeSolicitudesDeCambioDeDatos;
use App\Dominios\Seguridad\Aplicacion\ResolverSolicitudDeCambioDeDatos;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecSolicitudCambioDatos;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\RechazarSolicitudCambioDatosRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cola de las solicitudes de cambio de datos personales en el panel (ADR 0088, segundo paso): `GET /panel/verificacion/cambios-de-datos`
 * (las pendientes primero, con filtro por estado), `GET /panel/verificacion/cambios-de-datos/{solicitud}` (la persona, su cuenta, el motivo
 * y el antes y el después campo por campo), `POST .../aprobar` y `POST .../rechazar` (con motivo obligatorio). Las dos
 * resoluciones pasan por {@see ResolverSolicitudDeCambioDeDatos}; una ya resuelta responde 409.
 *
 * Gateada por `seguridad.solicitud_datos.ver` (y `.resolver` para resolver), verificados DENTRO del controlador contra el
 * ROL ACTIVO, como el resto del panel. Una solicitud inexistente es 404.
 */
final class SolicitudesCambioDatosController
{
    private const PERMISO_VER = 'seguridad.solicitud_datos.ver';

    private const PERMISO_RESOLVER = 'seguridad.solicitud_datos.resolver';

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly ColaDeSolicitudesDeCambioDeDatos $cola,
        private readonly ResolverSolicitudDeCambioDeDatos $resolver,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $estado = EstadoDeSolicitudDeCambio::tryFrom(TextoDeFiltro::de($request, 'estado'));
        $busqueda = TextoDeFiltro::de($request, 'q');

        return view('seguridad::pages.solicitudes-cambio-datos.index', [
            ...$this->autorizacion->cascara($request),
            'solicitudes' => $this->cola->listar($estado, $busqueda === '' ? null : $busqueda),
            'filtros' => ['q' => $busqueda, 'estado' => $estado?->value],
            'estadosFiltro' => array_map(static fn (EstadoDeSolicitudDeCambio $opcion): string => $opcion->value, EstadoDeSolicitudDeCambio::cases()),
        ]);
    }

    public function show(Request $request, int $solicitud): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $solicitud = $this->solicitud($solicitud);

        return view('seguridad::pages.solicitudes-cambio-datos.show', [
            ...$this->autorizacion->cascara($request),
            'solicitud' => $solicitud,
            'campos' => self::comparacion($solicitud),
            'puedeResolver' => $solicitud->estado === EstadoDeSolicitudDeCambio::Pendiente
                && $this->autorizacion->tienePermiso($request, self::PERMISO_RESOLVER),
        ]);
    }

    public function aprobar(Request $request, int $solicitud): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_RESOLVER), 403);
        $this->solicitud($solicitud);

        try {
            $this->resolver->aprobar($solicitud, $this->actorId($request));
        } catch (CambioDeDatosRechazado $excepcion) {
            return $this->fallo($solicitud, $excepcion);
        }

        return redirect()->route('panel.verificacion.cambios-de-datos.index')->with('estado', __('seguridad.solicitudes_datos.aprobada'));
    }

    public function rechazar(RechazarSolicitudCambioDatosRequest $request, int $solicitud): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_RESOLVER), 403);
        $this->solicitud($solicitud);

        try {
            $this->resolver->rechazar($solicitud, $this->actorId($request), (string) $request->validated('motivo'));
        } catch (CambioDeDatosRechazado $excepcion) {
            return $this->fallo($solicitud, $excepcion);
        }

        return redirect()->route('panel.verificacion.cambios-de-datos.index')->with('estado', __('seguridad.solicitudes_datos.rechazada'));
    }

    /**
     * Campo por campo, el valor de antes y el propuesto. Solo los campos que la solicitud cambia (los propuestos).
     *
     * @return list<array{campo: string, antes: string, despues: string}>
     */
    public static function comparacion(SecSolicitudCambioDatos $solicitud): array
    {
        $campos = [];
        foreach ($solicitud->datos_propuestos as $campo => $despues) {
            $campos[] = [
                'campo' => (string) $campo,
                'antes' => self::texto($solicitud->datos_anteriores[$campo] ?? null),
                'despues' => self::texto($despues),
            ];
        }

        return $campos;
    }

    private static function texto(mixed $valor): string
    {
        if (is_array($valor)) {
            $tipo = isset($valor['tipo']) ? strtoupper((string) $valor['tipo']) : '';
            $numero = (string) ($valor['numero'] ?? '');

            return trim("{$tipo} {$numero}") ?: '—';
        }

        return $valor === null || $valor === '' ? '—' : (string) $valor;
    }

    private function fallo(int $solicitud, CambioDeDatosRechazado $excepcion): RedirectResponse
    {
        // Ya resuelta (por otra persona o en otra pestaña): 409, como el caso de uso. Una regla de los datos que ya no se
        // cumple (p. ej. el documento ya es de otra persona) vuelve a la ficha con el mensaje.
        abort_if($excepcion->estadoHttp === 409, 409, $excepcion->getMessage());

        return redirect()->route('panel.verificacion.cambios-de-datos.show', $solicitud)->withErrors(['estado' => $excepcion->getMessage()]);
    }

    private function solicitud(int $id): SecSolicitudCambioDatos
    {
        return $this->cola->solicitud($id) ?? abort(404);
    }

    private function actorId(Request $request): int
    {
        return (int) $request->user('interno')->getAuthIdentifier();
    }
}
