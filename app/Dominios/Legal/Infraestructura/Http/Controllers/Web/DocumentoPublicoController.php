<?php

namespace App\Dominios\Legal\Infraestructura\Http\Controllers\Web;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use App\Dominios\Legal\Contratos\VersionLegalVigente;
use Illuminate\Support\Facades\Lang;
use Illuminate\View\View;

/**
 * `GET /terminos`, `GET /privacidad`, `GET /soporte` y `GET /eliminar-cuenta` (ADR 0099 punto 7): cada página
 * pública lee la versión vigente (= la última publicada) de su documento desde el módulo `Legal`, con el mismo
 * contenido que devuelve `GET /api/legal/documentos/{clave}` a las apps. Sin sesión.
 *
 * `/soporte` combina dos documentos: `soporte` (contacto y aviso de seguridad) y `preguntas_frecuentes` (los
 * grupos de preguntas); `/eliminar-cuenta` lee solo `eliminacion_cuenta`. La línea de tiempo «Qué pasa al pedirla»
 * y la tabla «Qué se elimina y qué se conserva» de esa página no entran en la forma genérica de secciones
 * (necesitan avisos de peligro y columnas propias): quedan fijas en la plantilla, leídas directo de
 * `lang/es/sitio.php` (ver `resources/views/sitio/eliminar-cuenta.blade.php`).
 *
 * Sin ninguna versión publicada todavía (una base que no corrió `LegalDocumentosSeeder`, o un esquema de prueba
 * parcial) cada página cae al mismo texto que tenía antes de este módulo (`lang/es/legal.php` + `config/legal.php`
 * para términos/privacidad, `lang/es/sitio.php` para los otros tres), igual que el resto de los respaldos
 * transitorios.
 *
 * `$empresa` no se pasa aquí: lo inyecta el view composer de `sitio.*`/`legal.documento` ya registrado en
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
            'version' => $this->documentosLegales->vigente($documento) ?? $this->respaldoLegal($documento),
        ]);
    }

    public function soporte(): View
    {
        return view('sitio.soporte', [
            'version' => $this->documentosLegales->vigente('soporte') ?? $this->respaldoSoporte(),
            'versionPreguntas' => $this->documentosLegales->vigente('preguntas_frecuentes') ?? $this->respaldoPreguntasFrecuentes(),
        ]);
    }

    public function eliminarCuenta(): View
    {
        return view('sitio.eliminar-cuenta', [
            'version' => $this->documentosLegales->vigente('eliminacion_cuenta') ?? $this->respaldoEliminacionCuenta(),
        ]);
    }

    private function respaldoLegal(string $documento): VersionLegalVigente
    {
        /** @var array<string, mixed> $lang */
        $lang = $this->texto("legal.{$documento}");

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

    private function respaldoEliminacionCuenta(): VersionLegalVigente
    {
        return new VersionLegalVigente(0, 'eliminacion_cuenta', '2026-1', now()->toDateString(), [
            'titulo' => $this->texto('sitio.eliminar_cuenta.titulo'),
            'titulo_pestana' => $this->texto('sitio.eliminar_cuenta.titulo_pestana'),
            'introduccion' => [$this->texto('sitio.eliminar_cuenta.texto'), $this->texto('sitio.eliminar_cuenta.separadas')],
            'secciones' => [
                [
                    'titulo' => $this->texto('sitio.eliminar_cuenta.como.titulo'),
                    'items' => $this->texto('sitio.eliminar_cuenta.como.pasos'),
                    'parrafos_finales' => [$this->texto('sitio.eliminar_cuenta.como.nota')],
                ],
                [
                    'titulo' => $this->texto('sitio.eliminar_cuenta.sin_acceso.titulo'),
                    'parrafos' => [$this->texto('sitio.eliminar_cuenta.sin_acceso.texto')],
                    'condicionales' => [
                        ['si' => 'correo', 'texto' => $this->texto('sitio.eliminar_cuenta.sin_acceso.correo')],
                    ],
                ],
                [
                    'titulo' => $this->texto('sitio.eliminar_cuenta.impedimentos.titulo'),
                    'parrafos' => [$this->texto('sitio.eliminar_cuenta.impedimentos.texto')],
                    'items' => $this->texto('sitio.eliminar_cuenta.impedimentos.items'),
                    'parrafos_finales' => [$this->texto('sitio.eliminar_cuenta.impedimentos.nota')],
                ],
            ],
        ]);
    }

    private function respaldoPreguntasFrecuentes(): VersionLegalVigente
    {
        /** @var array<int, array{titulo: string, descripcion: string, preguntas: array<int, array<string, string>>}> $grupos */
        $grupos = $this->texto('sitio.soporte.grupos');

        return new VersionLegalVigente(0, 'preguntas_frecuentes', '2026-1', now()->toDateString(), [
            'titulo' => $this->texto('sitio.soporte.preguntas_titulo'),
            'introduccion' => [],
            'secciones' => collect($grupos)
                ->map(fn (array $grupo): array => [
                    'titulo' => $grupo['titulo'],
                    'parrafos' => [$grupo['descripcion']],
                    'preguntas' => $grupo['preguntas'],
                ])
                ->values()
                ->all(),
        ]);
    }

    private function respaldoSoporte(): VersionLegalVigente
    {
        return new VersionLegalVigente(0, 'soporte', '2026-1', now()->toDateString(), [
            'titulo' => $this->texto('sitio.soporte.titulo'),
            'titulo_pestana' => $this->texto('sitio.soporte.titulo_pestana'),
            'introduccion' => [$this->texto('sitio.soporte.texto')],
            'secciones' => [
                ['titulo' => $this->texto('sitio.soporte.contacto_titulo'), 'parrafos' => [$this->texto('sitio.soporte.contacto_texto')]],
                ['titulo' => $this->texto('sitio.soporte.seguridad_titulo'), 'parrafos' => [$this->texto('sitio.soporte.seguridad_texto')]],
            ],
        ]);
    }

    /**
     * `Lang::get()` fijado en 'es', igual que `Lang::setLocale('es')` en `LegalDocumentosSeeder`: este respaldo es
     * el texto fijo que vivía antes del módulo `Legal`, siempre en español, sin importar el locale de la petición
     * (una ruta pública sin `app()->setLocale('es')` propio, como la de algún test que no es de este módulo).
     */
    /** @param  array<string, string>  $reemplazo */
    private function texto(string $clave, array $reemplazo = []): mixed
    {
        return Lang::get($clave, $reemplazo, 'es');
    }
}
