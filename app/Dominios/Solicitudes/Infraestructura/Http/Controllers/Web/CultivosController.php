<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Solicitudes\Aplicacion\GestionarCultivos;
use App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo;
use App\Dominios\Solicitudes\Dominio\Excepciones\CultivoInvalido;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\GuardarCultivoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * `/panel/cultivos*`: el catálogo de cultivos que la app del cliente ofrece como sugerencias.
 * Listado con búsqueda, alta, edición del nombre, activar o desactivar y eliminar (borrado lógico).
 *
 * Adaptador delgado (ADR 0008): las reglas (nombre único, normalización) viven en
 * {@see GestionarCultivos}. Gateado por `solicitudes.cultivo.ver`; toda mutación, por
 * `solicitudes.cultivo.gestionar`, ambos contra el ROL ACTIVO.
 */
final class CultivosController
{
    private const PERMISO_VER = 'solicitudes.cultivo.ver';

    private const PERMISO_GESTIONAR = 'solicitudes.cultivo.gestionar';

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, GestionarCultivos $cultivos): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $busqueda = TextoDeFiltro::de($request, 'q');
        $categoria = CategoriaDeCultivo::tryFrom(TextoDeFiltro::de($request, 'categoria'));

        return view('solicitudes::pages.cultivos.index', [
            ...$this->autorizacion->cascara($request),
            'cultivos' => $cultivos->listar($busqueda !== '' ? $busqueda : null, 15, $categoria),
            'filtros' => ['q' => $busqueda, 'categoria' => $categoria?->value ?? ''],
            'puedeGestionar' => $this->autorizacion->tienePermiso($request, self::PERMISO_GESTIONAR),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_GESTIONAR), 403);

        return view('solicitudes::pages.cultivos.create', [
            ...$this->autorizacion->cascara($request),
            'cultivo' => null,
        ]);
    }

    public function store(GuardarCultivoRequest $request, GestionarCultivos $cultivos): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_GESTIONAR), 403);

        try {
            $cultivos->crear((string) $request->validated('nombre'), CategoriaDeCultivo::from((string) $request->validated('categoria')));
        } catch (CultivoInvalido $excepcion) {
            return redirect()->back()->withInput()->withErrors([$excepcion->campo ?? 'nombre' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.cultivos.index')->with('estado', __('solicitudes.cultivos.creado'));
    }

    public function edit(Request $request, Cultivo $cultivo): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_GESTIONAR), 403);

        return view('solicitudes::pages.cultivos.edit', [
            ...$this->autorizacion->cascara($request),
            'cultivo' => $cultivo,
        ]);
    }

    public function update(GuardarCultivoRequest $request, Cultivo $cultivo, GestionarCultivos $cultivos): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_GESTIONAR), 403);

        try {
            $cultivos->renombrar($cultivo, (string) $request->validated('nombre'), CategoriaDeCultivo::from((string) $request->validated('categoria')));
        } catch (CultivoInvalido $excepcion) {
            return redirect()->back()->withInput()->withErrors([$excepcion->campo ?? 'nombre' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.cultivos.index')->with('estado', __('solicitudes.cultivos.actualizado'));
    }

    /** `POST /panel/cultivos/{cultivo}/activo`: alterna entre activo (se sugiere en la app) e inactivo. */
    public function alternarActivo(Request $request, Cultivo $cultivo, GestionarCultivos $cultivos): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_GESTIONAR), 403);

        $cultivos->cambiarActivo($cultivo, ! $cultivo->activo);

        return redirect()->back()->with('estado', __($cultivo->activo ? 'solicitudes.cultivos.activado' : 'solicitudes.cultivos.desactivado'));
    }

    public function destroy(Request $request, Cultivo $cultivo, GestionarCultivos $cultivos): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_GESTIONAR), 403);

        $cultivos->eliminar($cultivo);

        return redirect()->route('panel.cultivos.index')->with('estado', __('solicitudes.cultivos.eliminado'));
    }
}
