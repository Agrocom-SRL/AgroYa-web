<?php

namespace App\Dominios\Legal\Infraestructura\Http\Controllers\Web;

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\HuellaDelBorrador;
use App\Dominios\Legal\Aplicacion\ListarDocumentosLegales;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use App\Dominios\Legal\Contratos\VersionLegalVigente;
use App\Dominios\Legal\Dominio\Excepciones\BorradorCambiado;
use App\Dominios\Legal\Dominio\Excepciones\VersionYaPublicada;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Http\FormularioLegal;
use App\Dominios\Legal\Infraestructura\Http\ReemplazosLegales;
use App\Dominios\Legal\Infraestructura\Http\Requests\GuardarBorradorLegalRequest;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\DatosPublicosEmpresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

    public function show(Request $request, string $documento, AutorizacionPanelWeb $autorizacion, DatosPublicosEmpresa $empresa): View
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
                'marcas' => ReemplazosLegales::de($empresa->todos()),
                'huella' => HuellaDelBorrador::de($fila['documento']),
                'cambios' => $fila['borrador'] === null ? null : FormularioLegal::cambios(
                    $fila['vigente']->contenido ?? self::CONTENIDO_VACIO,
                    $fila['borrador']->contenido,
                    [...array_keys(ReemplazosLegales::de($empresa->todos())), ':valor'],
                ),
                'datosEmpresa' => $empresa->todos(),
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

        $fila = (new ListarDocumentosLegales)->ejecutar()->firstWhere('documento.clave', $documento);
        $anterior = ($fila['borrador'] ?? $fila['vigente'])->contenido ?? [];

        try {
            $guardar->ejecutar(
                $documento,
                FormularioLegal::conservarOrden($request->contenido(), $anterior),
                (string) $request->input('huella'),
            );
        } catch (BorradorCambiado) {
            return redirect()
                ->route('panel.organizacion.legal.show', ['documento' => $documento])
                ->withInput()
                ->with('conflicto', true)
                ->withErrors(['huella' => __('legal.panel.visual.conflicto_guardar')]);
        }

        return redirect()
            ->route('panel.organizacion.legal.show', ['documento' => $documento])
            ->with('estado', __('legal.panel.borrador_guardado'));
    }

    /** Antes de enviar, el editor comprueba que la sesión sigue viva y toma el token vigente. */
    public function sesion(Request $request, AutorizacionPanelWeb $autorizacion): JsonResponse
    {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_EDITAR), 403);

        return response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store, private');
    }

    /** La página pública con lo que hay en el editor, sin guardar nada. Solo para quien puede editar. */
    public function vistaPrevia(
        GuardarBorradorLegalRequest $request,
        string $documento,
        AutorizacionPanelWeb $autorizacion,
        DocumentosLegalesPublicos $publicos,
    ): Response {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_EDITAR), 403);
        abort_unless(in_array($documento, LegDocumento::CLAVES, true), 404);

        $fila = (new ListarDocumentosLegales)->ejecutar()->firstWhere('documento.clave', $documento);

        return $this->paginaPublica(new VersionLegalVigente(
            0,
            $documento,
            $fila['borrador']->version ?? $fila['vigente']->version ?? '—',
            now()->toDateString(),
            $request->contenido(),
        ), $publicos);
    }

    /** Una versión ya publicada, como la vio el público, en solo lectura. */
    public function verVersion(
        Request $request,
        string $documento,
        int $version,
        AutorizacionPanelWeb $autorizacion,
        DocumentosLegalesPublicos $publicos,
    ): Response {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_VER), 403);
        abort_unless(in_array($documento, LegDocumento::CLAVES, true), 404);

        $fila = (new ListarDocumentosLegales)->ejecutar()->firstWhere('documento.clave', $documento);
        $publicada = $fila['historial']->firstWhere('id', $version);
        abort_if($publicada === null, 404);

        return $this->paginaPublica(new VersionLegalVigente(
            $publicada->id,
            $documento,
            $publicada->version,
            (string) $publicada->vigente_desde?->toDateString(),
            $publicada->contenido,
        ), $publicos);
    }

    private function paginaPublica(VersionLegalVigente $version, DocumentosLegalesPublicos $publicos): Response
    {
        $otro = fn (string $clave): VersionLegalVigente => $publicos->vigente($clave)
            ?? new VersionLegalVigente(0, $clave, '—', now()->toDateString(), self::CONTENIDO_VACIO);

        [$vista, $datos] = match ($version->clave) {
            'soporte' => ['sitio.soporte', ['version' => $version, 'versionPreguntas' => $otro('preguntas_frecuentes')]],
            'preguntas_frecuentes' => ['sitio.soporte', ['version' => $otro('soporte'), 'versionPreguntas' => $version]],
            'eliminacion_cuenta' => ['sitio.eliminar-cuenta', ['version' => $version]],
            default => ['legal.documento', ['documento' => $version->clave, 'version' => $version]],
        };

        return response()->view($vista, $datos)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store, private',
        ]);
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
            $publicar->ejecutar(
                $version,
                (int) $request->user('interno')?->getAuthIdentifier(),
                huella: (string) $request->input('huella'),
            );
        } catch (BorradorCambiado) {
            return redirect()
                ->route('panel.organizacion.legal.show', ['documento' => $documento])
                ->withErrors(['huella' => __('legal.panel.visual.conflicto_publicar')]);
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
