<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Negociacion\Aplicacion\ModerarReportesDelChat;
use App\Dominios\Negociacion\Dominio\EstadoDeReporte;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Dominio\ResolucionDeReporte;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\ResolverReporteDelChatRequest;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Moderación de los reportes del chat desde el panel (ADR 0047, puntos 16 y 17), al estilo de la moderación de
 * calificaciones: `GET /panel/reportes-chat` (la cola, lo abierto primero), `GET /panel/reportes-chat/{reporte}` (la ficha con
 * lo reportado y su contexto, solo mientras está abierto), la foto reportada y `POST .../resolver` (con decisión y motivo).
 *
 * Gateada por `negociacion.reporte.ver` (y `.resolver` para resolver), verificados DENTRO del controlador contra el ROL
 * ACTIVO (invariante 10). Un reporte ajeno o inexistente es 404; leer el contexto deja constancia en la bitácora.
 */
final class ReportesDelChatController
{
    private const PERMISO_VER = 'negociacion.reporte.ver';

    private const PERMISO_RESOLVER = 'negociacion.reporte.resolver';

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly ModerarReportesDelChat $moderar,
        private readonly LecturaCuentas $cuentas,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $estado = TextoDeFiltro::de($request, 'estado');
        $busqueda = TextoDeFiltro::de($request, 'q');
        $reportantePor = TextoDeFiltro::de($request, 'reportante_por');
        $reportes = $this->moderar->listar(
            $estado === '' ? null : $estado,
            $busqueda === '' ? null : $busqueda,
            $reportantePor === '' ? null : $reportantePor
        );

        return view('negociacion::pages.reportes-chat.index', [
            ...$this->autorizacion->cascara($request),
            'reportes' => $reportes,
            'nombres' => $this->nombres($reportes->getCollection()->all()),
            'filtros' => ['q' => $busqueda, 'estado' => $estado === '' ? null : $estado, 'reportante_por' => $reportantePor === '' ? null : $reportantePor],
            'estadosFiltro' => array_map(static fn (EstadoDeReporte $estado): string => $estado->value, EstadoDeReporte::cases()),
            'reportantePorFiltro' => ['cliente', 'proveedor'],
        ]);
    }

    public function show(Request $request, int $reporte): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $reporte = $this->reporte($reporte);
        $mensajes = $this->moderar->leerContexto($this->actorId($request), $reporte);

        return view('negociacion::pages.reportes-chat.show', [
            ...$this->autorizacion->cascara($request),
            'reporte' => $reporte,
            'nombres' => $this->nombres([$reporte]),
            'mensajes' => $mensajes,
            'puedeResolver' => $reporte->estaAbierto() && $this->autorizacion->tienePermiso($request, self::PERMISO_RESOLVER),
            'resoluciones' => ResolucionDeReporte::cases(),
        ]);
    }

    /** `GET /panel/reportes-chat/{reporte}/fotos/{mensaje}`: una foto del rango reportado, mientras el reporte está abierto. */
    public function foto(Request $request, int $reporte, int $mensaje): BinaryFileResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        try {
            $ruta = $this->moderar->rutaDeFoto($this->reporte($reporte), $mensaje, VarianteDeMedio::Media);
        } catch (NegociacionInvalida) {
            abort(404);
        }

        return response()->file($ruta, ['Cache-Control' => 'private, no-store']);
    }

    public function resolver(ResolverReporteDelChatRequest $request, int $reporte): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_RESOLVER), 403);

        try {
            $this->moderar->resolver($this->actorId($request), $reporte, (string) $request->validated('resolucion'), (string) $request->validated('motivo'));
        } catch (NegociacionInvalida $excepcion) {
            abort_if($excepcion->estatus === 404, 404);

            return redirect()->route('panel.reportes-chat.show', $reporte)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.reportes-chat.index')->with('estado', __('negociacion.panel.reporte_resuelto'));
    }

    private function reporte(int $id): Reporte
    {
        try {
            return $this->moderar->reporte($id);
        } catch (NegociacionInvalida) {
            abort(404);
        }
    }

    private function actorId(Request $request): int
    {
        return (int) $request->user('interno')->getAuthIdentifier();
    }

    /**
     * Nombres legibles de quien reportó y de quien fue reportado, por los contratos de `Seguridad`.
     *
     * @param  list<Reporte>  $reportes
     * @return array<int, string> por id de cuenta
     */
    private function nombres(array $reportes): array
    {
        $ids = [];
        foreach ($reportes as $reporte) {
            $ids[] = $reporte->reportante_usuario_id;
            if ($reporte->reportado_usuario_id !== null) {
                $ids[] = $reporte->reportado_usuario_id;
            }
        }

        $nombres = [];
        foreach ($this->cuentas->porIds(array_values(array_unique($ids))) as $id => $cuenta) {
            $nombres[$id] = $cuenta->nombre;
        }

        return $nombres;
    }
}
