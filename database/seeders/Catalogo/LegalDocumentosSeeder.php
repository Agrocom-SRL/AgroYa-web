<?php

namespace Database\Seeders\Catalogo;

use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;

/**
 * Siembra el catálogo de documentos legales y de ayuda (ADR 0099 punto 7) y, si el documento todavía no tiene
 * ninguna versión, su primera versión publicada — con el mismo texto que hoy viven en `lang/es/legal.php`
 * (términos y privacidad) y en los grupos de preguntas de `lang/es/sitio.php` (soporte), para no perder nada al
 * mover el contenido a la base de datos.
 *
 * Corre en todos los entornos, producción incluida (igual que `DatosOrganizacionSeeder`). Idempotente: no toca un
 * documento que ya tiene una versión (publicada o borrador) — esta siembra es solo para arrancar, no vuelve a
 * pisar lo que el panel ya editó.
 *
 * `eliminacion_cuenta` transcribe el texto completo de `sitio/eliminar-cuenta.blade.php` salvo dos bloques que no
 * caben en la forma genérica de secciones (`titulo`/`parrafos`/`items`/`preguntas`/`condicionales`) y quedan fijos
 * en la plantilla, leídos directo de `lang/es/sitio.php` (ver `resources/views/sitio/eliminar-cuenta.blade.php`):
 * la línea de tiempo «Qué pasa al pedirla» (con sus avisos de peligro) y la tabla «Qué se elimina y qué se
 * conserva». `preguntas_frecuentes` transcribe los cuatro grupos de preguntas completos de `sitio.soporte.grupos`.
 */
class LegalDocumentosSeeder extends Seeder
{
    public function run(): void
    {
        Lang::setLocale('es');

        foreach ($this->contenidos() as $clave => $contenido) {
            /** @var LegDocumento $documento */
            $documento = LegDocumento::query()->firstOrCreate(
                ['clave' => $clave],
                ['nombre' => Lang::get("legal.panel.documentos.{$clave}")],
            );

            if ($documento->versiones()->exists()) {
                continue;
            }

            LegVersion::query()->create([
                'documento_id' => $documento->id,
                'version' => '2026-1',
                'contenido' => $contenido,
                'vigente_desde' => Carbon::now()->toDateString(),
                'publicada_en' => Carbon::now(),
                'publicada_por' => null,
            ]);
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function contenidos(): array
    {
        return [
            'terminos' => $this->comoDocumento(Lang::get('legal.terminos')),
            'privacidad' => $this->comoDocumento(Lang::get('legal.privacidad')),
            'eliminacion_cuenta' => [
                'titulo' => Lang::get('sitio.eliminar_cuenta.titulo'),
                'titulo_pestana' => Lang::get('sitio.eliminar_cuenta.titulo_pestana'),
                // Sin reemplazos: el marcador ":titular" queda literal en el contenido guardado — lo resuelve la
                // vista al mostrarlo (`sinHuecos`, con `config('legal.titular')`), igual que en términos y privacidad.
                'introduccion' => [Lang::get('sitio.eliminar_cuenta.texto'), Lang::get('sitio.eliminar_cuenta.separadas')],
                'secciones' => [
                    [
                        'titulo' => Lang::get('sitio.eliminar_cuenta.como.titulo'),
                        'items' => Lang::get('sitio.eliminar_cuenta.como.pasos'),
                        'parrafos_finales' => [Lang::get('sitio.eliminar_cuenta.como.nota')],
                    ],
                    [
                        'titulo' => Lang::get('sitio.eliminar_cuenta.sin_acceso.titulo'),
                        'parrafos' => [Lang::get('sitio.eliminar_cuenta.sin_acceso.texto')],
                        // Condicional ':valor', igual que en términos/privacidad: solo se muestra si el correo de
                        // la empresa está configurado (`sec_datos_empresa`); lo resuelve la vista con $valores['correo'].
                        'condicionales' => [
                            ['si' => 'correo', 'texto' => Lang::get('sitio.eliminar_cuenta.sin_acceso.correo')],
                        ],
                    ],
                    [
                        'titulo' => Lang::get('sitio.eliminar_cuenta.impedimentos.titulo'),
                        'parrafos' => [Lang::get('sitio.eliminar_cuenta.impedimentos.texto')],
                        'items' => Lang::get('sitio.eliminar_cuenta.impedimentos.items'),
                        'parrafos_finales' => [Lang::get('sitio.eliminar_cuenta.impedimentos.nota')],
                    ],
                ],
            ],
            'preguntas_frecuentes' => [
                'titulo' => Lang::get('sitio.soporte.preguntas_titulo'),
                'introduccion' => [],
                'secciones' => collect(Lang::get('sitio.soporte.grupos'))
                    ->map(fn (array $grupo): array => [
                        'titulo' => $grupo['titulo'],
                        'parrafos' => [$grupo['descripcion']],
                        'preguntas' => $grupo['preguntas'],
                    ])
                    ->values()
                    ->all(),
            ],
            'soporte' => [
                'titulo' => Lang::get('sitio.soporte.titulo'),
                'titulo_pestana' => Lang::get('sitio.soporte.titulo_pestana'),
                // Sin reemplazos: ver la nota de ":titular" en `eliminacion_cuenta` arriba.
                'introduccion' => [Lang::get('sitio.soporte.texto')],
                'secciones' => [
                    ['titulo' => Lang::get('sitio.soporte.contacto_titulo'), 'parrafos' => [Lang::get('sitio.soporte.contacto_texto')]],
                    ['titulo' => Lang::get('sitio.soporte.seguridad_titulo'), 'parrafos' => [Lang::get('sitio.soporte.seguridad_texto')]],
                ],
            ],
        ];
    }

    /** @param  array<string, mixed>  $lang  Forma de `lang/es/legal.php` (`titulo`, `introduccion`, `secciones`), ya la misma que `contenido`.
     *  @return array<string, mixed> */
    private function comoDocumento(array $lang): array
    {
        return [
            'titulo' => $lang['titulo'],
            'titulo_pestana' => $lang['titulo_pestana'] ?? null,
            'introduccion' => $lang['introduccion'] ?? [],
            'secciones' => $lang['secciones'] ?? [],
        ];
    }
}
