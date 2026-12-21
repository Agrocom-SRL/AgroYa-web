<?php

namespace App\Dominios\Legal\Infraestructura\Http\Controllers\Web;

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\ListarDocumentosLegales;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Dominio\Excepciones\VersionYaPublicada;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Http\FormularioLegal;
use App\Dominios\Legal\Infraestructura\Http\Requests\GuardarBorradorLegalRequest;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Editor de los documentos legales versionados de Panel › Organización › Legal (ADR 0099 punto 7): listar los
 * cinco documentos, ver el historial de versiones publicadas de uno, crear o editar su borrador y publicarlo.
 *
 * Permisos de grano fino, mismo criterio que el resto del panel: `ver` gatea la pantalla completa, `editar` gatea
 * guardar un borrador y publicar.
 *
 * Adaptador delgado (ADR 0008): la lógica (inmutabilidad de lo publicado, numeración de versión, qué es "vigente")
 * vive en `App\Dominios\Legal\Aplicacion\*`, no aquí.
 */
final class LegalController
{
    private const PERMISO_VER = 'seguridad.legal.ver';

    private const PERMISO_EDITAR = 'seguridad.legal.editar';

    /** Lo que muestra el editor de un documento que todavía no tiene ninguna versión. */
    private const CONTENIDO_VACIO = ['titulo' => '', 'introduccion' => [], 'secciones' => []];

    public function index(Request $request, AutorizacionPanelWeb $autorizacion, ListarDocumentosLegales $listar): View
    {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        return view('legal::pages.legal.index', array_merge(
            $autorizacion->cascara($request),
            [
                'documentos' => $listar->ejecutar(),
                'puedeEditar' => $autorizacion->tienePermiso($request, self::PERMISO_EDITAR),
            ],
        ));
    }

    public function show(Request $request, string $documento, AutorizacionPanelWeb $autorizacion): View
    {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_VER), 403);
        abort_unless(in_array($documento, LegDocumento::CLAVES, true), 404);

        $fila = (new ListarDocumentosLegales)->ejecutar()->firstWhere('documento.clave', $documento);
        $version = $fila['borrador'] ?? $fila['vigente'];

        return view('legal::pages.legal.detalle', array_merge(
            $autorizacion->cascara($request),
            [
                'clave' => $documento,
                'documento' => $fila['documento'],
                'vigente' => $fila['vigente'],
                'borrador' => $fila['borrador'],
                'historial' => $fila['historial'],
                'puedeEditar' => $autorizacion->tienePermiso($request, self::PERMISO_EDITAR),
                'formulario' => FormularioLegal::aFormulario($version !== null ? $version->contenido : self::CONTENIDO_VACIO),
            ],
        ));
    }

    public function guardarBorrador(
        GuardarBorradorLegalRequest $request,
        string $documento,
        AutorizacionPanelWeb $autorizacion,
        GuardarBorradorDeDocumento $guardar,
    ): RedirectResponse {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_EDITAR), 403);
        abort_unless(in_array($documento, LegDocumento::CLAVES, true), 404);

        $guardar->ejecutar($documento, $request->contenido());

        return redirect()
            ->route('panel.organizacion.legal.show', ['documento' => $documento])
            ->with('estado', __('legal.panel.borrador_guardado'));
    }

    public function publicar(
        Request $request,
        string $documento,
        int $version,
        AutorizacionPanelWeb $autorizacion,
        PublicarVersionDeDocumento $publicar,
    ): RedirectResponse {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_EDITAR), 403);
        abort_unless(in_array($documento, LegDocumento::CLAVES, true), 404);

        try {
            $publicar->ejecutar($version, (int) $request->user('interno')?->getAuthIdentifier());
        } catch (VersionYaPublicada) {
            return redirect()
                ->route('panel.organizacion.legal.show', ['documento' => $documento])
                ->withErrors(['version' => __('legal.panel.version_ya_publicada')]);
        }

        return redirect()
            ->route('panel.organizacion.legal.show', ['documento' => $documento])
            ->with('estado', __('legal.panel.version_publicada'));
    }
}
