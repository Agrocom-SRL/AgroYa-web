<?php

namespace App\Dominios\Legal\Infraestructura\Http\Controllers\Web;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use Illuminate\View\View;

/**
 * `GET /terminos` y `GET /privacidad` (ADR 0099 punto 7): la página pública lee la versión vigente (= la última
 * publicada) del documento desde el módulo `Legal`, con el mismo contenido que devuelve `GET /api/legal/
 * documentos/{clave}` a las apps. Sin sesión: las enlazan las fichas de las tiendas y las apps.
 *
 * `$empresa` no se pasa aquí: lo inyecta el view composer de `legal.documento` ya registrado en
 * `SeguridadServiceProvider` (razón social, NIT, contacto y demás datos de Panel › Organización).
 */
final class DocumentoPublicoController
{
    public function __construct(private readonly DocumentosLegalesPublicos $documentosLegales) {}

    public function mostrar(string $documento): View
    {
        abort_unless(in_array($documento, ['terminos', 'privacidad'], true), 404);

        $vigente = $this->documentosLegales->vigente($documento);

        abort_if($vigente === null, 404);

        return view('legal.documento', [
            'documento' => $documento,
            'version' => $vigente,
        ]);
    }
}
