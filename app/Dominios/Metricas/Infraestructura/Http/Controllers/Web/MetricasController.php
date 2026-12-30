<?php

namespace App\Dominios\Metricas\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Metricas\Aplicacion\ArmarInformeDeEquipo;
use App\Dominios\Metricas\Aplicacion\CalcularMetricas;
use App\Dominios\Metricas\Dominio\PeriodoDeInforme;
use App\Dominios\Metricas\Dominio\PeriodoDeMetricas;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Métricas del mercado del panel (`GET /panel/metricas`, especificación §14):
 * solicitudes, adjudicación, rondas de negociación, calificación, reclamos, tiempo hasta
 * la aceptación e ingreso, de los últimos 7, 30 o 90 días. Solo lectura.
 *
 * Gateada por `metricas.panel.ver`, verificado DENTRO del controlador contra el
 * ROL ACTIVO (invariante 10).
 */
final class MetricasController
{
    private const PERMISO_VER = 'metricas.panel.ver';

    private const POR_PAGINA = 15;

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, CalcularMetricas $calcular): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $periodo = PeriodoDeMetricas::de(TextoDeFiltro::de($request, 'dias'), new DateTimeImmutable);

        return view('metricas::pages.metricas.index', [
            ...$this->autorizacion->cascara($request),
            'metricas' => $calcular->ejecutar($periodo),
            'diasValidos' => PeriodoDeMetricas::DIAS_VALIDOS,
        ]);
    }

    /** `GET /panel/metricas/equipo`: el equipo Agrocom frente a los independientes, con el mismo permiso. */
    public function equipo(Request $request, ArmarInformeDeEquipo $informe): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $cascara = $this->autorizacion->cascara($request);
        $filtros = ['desde' => TextoDeFiltro::de($request, 'desde'), 'hasta' => TextoDeFiltro::de($request, 'hasta')];
        $periodo = PeriodoDeInforme::de($filtros['desde'], $filtros['hasta'], new DateTimeImmutable, ($cascara['zonaHoraria'] ?? null) ?: config('app.timezone'));
        $datos = $informe->ejecutar($periodo);
        $pagina = LengthAwarePaginator::resolveCurrentPage();

        return view('metricas::pages.metricas.equipo', [
            ...$cascara,
            'informe' => $datos,
            'periodo' => $periodo,
            'filtros' => $filtros,
            'operadores' => new LengthAwarePaginator(
                array_slice($datos['operadores'], ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA),
                count($datos['operadores']),
                self::POR_PAGINA,
                $pagina,
                ['path' => $request->url(), 'query' => $request->query()],
            ),
        ]);
    }
}
