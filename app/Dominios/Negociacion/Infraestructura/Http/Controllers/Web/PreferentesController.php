<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Web;

use App\Dominios\Negociacion\Aplicacion\ConfigurarPreferentes;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\PreferentesRequest;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** `/panel/configuracion/preferentes` (ADR 0120), con su permiso propio comprobado contra el rol activo. */
final class PreferentesController
{
    private const PERMISO = 'negociacion.preferentes.gestionar';

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly ConfigurarPreferentes $preferentes,
    ) {}

    public function index(Request $request): View
    {
        $this->exigirPermiso($request);

        return $this->pantalla($request, $this->preferentes->actual(), null);
    }

    public function actualizar(PreferentesRequest $request): RedirectResponse
    {
        $this->exigirPermiso($request);
        $this->preferentes->guardar($request->datos());

        return redirect()->route('panel.preferentes.index')->with('estado', __('negociacion.preferentes.guardada'));
    }

    public function efecto(PreferentesRequest $request): View
    {
        $this->exigirPermiso($request);
        $datos = $request->datos();

        return $this->pantalla($request, $datos, $this->preferentes->efecto($datos));
    }

    private function exigirPermiso(Request $request): void
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO), 403);
    }

    /**
     * @param  array<string, mixed>  $valores
     * @param  array{total: int, preferentes: int}|null  $efecto
     */
    private function pantalla(Request $request, array $valores, ?array $efecto): View
    {
        // Tras un error de validación vuelve lo escrito; las listas sin marcar no llegan y quedan vacías.
        if ($efecto === null && $request->old('minutos') !== null) {
            $valores = [
                ...$valores,
                'limpiezas' => [],
                'cultivos' => [],
                'provincias' => [],
                ...(array) $request->old(),
                'encendida' => $request->old('encendida') !== null,
            ];
        }

        $guardados = $this->preferentes->actual();
        $activos = $this->preferentes->cultivosActivos();
        $cultivos = array_combine($activos, $activos);

        foreach ($guardados['cultivos'] as $cultivo) {
            $cultivos[$cultivo] ??= __('negociacion.preferentes.fuera_de_catalogo', ['nombre' => $cultivo]);
        }

        $departamentos = $this->preferentes->departamentos();
        $conocidas = array_merge([], ...array_map(static fn (array $d): array => array_column($d['provincias'], 'codigo'), $departamentos));

        // Lo marcado va primero, para que se vea al abrir la pantalla.
        $primero = static fn (array $opciones, array $marcadas): array => array_intersect_key($opciones, array_flip($marcadas)) + $opciones;
        $provinciasMarcadas = (array) $valores['provincias'];

        // Las hectáreas se guardan con punto y el panel las muestra con coma.
        $valores['hectareas_minimas'] = str_replace('.', ',', (string) $valores['hectareas_minimas']);

        return view('negociacion::pages.preferentes', [
            ...$this->autorizacion->cascara($request),
            'valores' => $valores,
            'encendidaHoy' => $guardados['encendida'],
            'limpiezas' => collect($this->preferentes->limpiezas())->mapWithKeys(fn (string $v): array => [$v => __("solicitudes.limpieza.{$v}")])->all(),
            'cultivos' => $primero($cultivos, (array) $valores['cultivos']),
            'departamentos' => array_map(static fn (array $departamento): array => [
                'codigo' => $departamento['codigo'],
                'nombre' => $departamento['nombre'],
                'opciones' => $primero(array_column($departamento['provincias'], 'nombre', 'codigo'), $provinciasMarcadas),
                'elegidas' => count(array_intersect(array_column($departamento['provincias'], 'codigo'), $provinciasMarcadas)),
            ], $departamentos),
            'provinciasRetiradas' => array_values(array_diff($guardados['provincias'], $conocidas)),
            'efecto' => $efecto,
            'dias' => ConfigurarPreferentes::DIAS_DEL_EFECTO,
        ]);
    }
}
