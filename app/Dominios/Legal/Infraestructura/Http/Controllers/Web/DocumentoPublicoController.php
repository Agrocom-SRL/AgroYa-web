<?php

namespace App\Dominios\Legal\Infraestructura\Http\Controllers\Web;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use App\Dominios\Legal\Contratos\VersionLegalVigente;
use Illuminate\Support\Facades\Lang;
use Illuminate\View\View;

/**
 * `GET /terminos` y `GET /privacidad` (ADR 0099 punto 7): la página pública lee la versión vigente (= la última
 * publicada) del documento desde el módulo `Legal`, con el mismo contenido que devuelve `GET /api/legal/
 * documentos/{clave}` a las apps. Sin sesión: las enlazan las fichas de las tiendas y las apps.
 *
 * Sin ninguna versión publicada todavía (una base que no corrió `LegalDocumentosSeeder`, o un esquema de prueba
 * parcial que no migró `leg_documentos`/`leg_versiones`) la página cae al mismo texto y versión que tenía antes de
 * este módulo (`lang/es/legal.php` + `config/legal.php`), igual que el resto de los respaldos transitorios.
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

        return view('legal.documento', [
            'documento' => $documento,
            'version' => $this->documentosLegales->vigente($documento) ?? $this->respaldo($documento),
        ]);
    }

    private function respaldo(string $documento): VersionLegalVigente
    {
        /** @var array<string, mixed> $lang */
        $lang = Lang::get("legal.{$documento}");

        return new VersionLegalVigente(
            0,
            $documento,
            (string) config("legal.documentos.{$documento}.version"),
            (string) config("legal.documentos.{$documento}.vigente_desde"),
            [
                'titulo' => $lang['titulo'],
                'titulo_pestana' => $lang['titulo_pestana'] ?? null,
                'introduccion' => $lang['introduccion'] ?? [],
                'secciones' => $lang['secciones'] ?? [],
            ],
        );
    }
}
