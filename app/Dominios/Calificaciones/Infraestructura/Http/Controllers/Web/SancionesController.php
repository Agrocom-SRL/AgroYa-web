<?php

namespace App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Web;

use App\Dominios\Calificaciones\Aplicacion\ResolverPenalizacion;
use App\Dominios\Calificaciones\Aplicacion\ResolverRestriccion;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Restriccion;
use App\Dominios\Calificaciones\Infraestructura\Http\Requests\ResolverSancionRequest;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Indicadores\Contratos\PestanasDeConducta;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Penalizaciones por rescisión y restricciones de cuenta (ADR 0058): `GET /panel/sanciones` lista las penalizaciones
 * provisionales (fuerza mayor o incumplimiento de la contraparte) con su evidencia, para exonerarlas, confirmarlas o
 * trasladarlas a la contraparte, y las restricciones que el sistema propuso por reincidencia (o ya confirmadas, con su
 * apelación), para confirmarlas, rechazarlas o levantarlas. Cada decisión es un registro del administrador.
 *
 * Gateada por `calificaciones.sancion.ver` (y `.resolver` para las acciones), verificados DENTRO del controlador contra el
 * ROL ACTIVO (invariante 10).
 */
final class SancionesController
{
    private const PERMISO_VER = 'calificaciones.sancion.ver';

    private const PERMISO_RESOLVER = 'calificaciones.sancion.resolver';

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, PestanasDeConducta $pestanas): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $busqueda = TextoDeFiltro::de($request, 'q');
        $buscar = static function (Builder $consulta) use ($busqueda): void {
            if ($busqueda === '') {
                return;
            }

            $consulta->where(static function (Builder $donde) use ($busqueda): void {
                $donde->where('motivo', 'like', '%'.addcslashes($busqueda, '%_\\').'%');

                if (ctype_digit(ltrim($busqueda, '#'))) {
                    $donde->orWhere('solicitud_id', (int) ltrim($busqueda, '#'));
                }
            });
        };

        $penalizaciones = Penalizacion::query()
            ->tap($buscar)
            ->where('estado', 'provisional')
            ->whereDoesntHave('resolucion')
            ->with('evidencias')
            ->orderBy('evidencia_hasta')
            ->orderBy('id')
            ->get();

        $restricciones = Restriccion::query()
            ->tap($buscar)
            ->with(['resoluciones', 'apelacion'])
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (Restriccion $restriccion): Restriccion {
                $ultima = $restriccion->resoluciones->last();
                $restriccion->setAttribute('situacion', match (true) {
                    $ultima === null => 'propuesta',
                    $ultima->decision === 'confirmada' && ($ultima->hasta === null || $ultima->hasta->isFuture()) => 'vigente',
                    $ultima->decision === 'confirmada' => 'vencida',
                    default => $ultima->decision,
                });

                return $restriccion;
            });

        return view('calificaciones::pages.sanciones.index', [
            ...$this->autorizacion->cascara($request),
            'pestanas' => $pestanas->para($request, 'penalizaciones'),
            'penalizaciones' => $penalizaciones,
            'restricciones' => $restricciones,
            'filtros' => ['q' => $busqueda],
            'puedeResolver' => $this->autorizacion->tienePermiso($request, self::PERMISO_RESOLVER),
        ]);
    }

    /** La dirección de antes (avisos, marcadores) llega a su pestaña. */
    public function anterior(Request $request): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        return redirect()->route('panel.calificaciones.penalizaciones', $request->query());
    }

    public function resolverPenalizacion(ResolverSancionRequest $request, int $penalizacion, ResolverPenalizacion $resolver): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_RESOLVER), 403);

        try {
            $resolver->ejecutar($this->actorId($request), $penalizacion, (string) $request->validated('decision'), (string) $request->validated('motivo'));
        } catch (CalificacionInvalida $excepcion) {
            return redirect()->route('panel.calificaciones.penalizaciones')->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.calificaciones.penalizaciones')->with('estado', __('calificaciones.sanciones.penalizacion_resuelta'));
    }

    public function resolverRestriccion(ResolverSancionRequest $request, int $restriccion, ResolverRestriccion $resolver): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_RESOLVER), 403);

        try {
            $resolver->ejecutar($this->actorId($request), $restriccion, (string) $request->validated('decision'), (string) $request->validated('motivo'));
        } catch (CalificacionInvalida $excepcion) {
            return redirect()->route('panel.calificaciones.penalizaciones')->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.calificaciones.penalizaciones')->with('estado', __('calificaciones.sanciones.restriccion_resuelta'));
    }

    private function actorId(Request $request): int
    {
        return (int) $request->user('interno')->getAuthIdentifier();
    }
}
