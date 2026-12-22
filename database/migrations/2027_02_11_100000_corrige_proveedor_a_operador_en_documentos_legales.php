<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Lang;

/**
 * Corrige, en los documentos legales que ya tienen una versión publicada, el texto que seguía diciendo
 * «proveedor» por «operador» (decisión del dueño del 2026-12-22: ninguna página pública distingue ya esos dos
 * términos — ADR 0101). Afecta solo a `terminos`, `privacidad` y `preguntas_frecuentes`: son los tres documentos
 * cuyo contenido versionado (ADR 0099 punto 7) tenía el texto corregido en esta misma rama, en
 * `lang/es/legal.php` y en los grupos de `lang/es/sitio.php` (`soporte.grupos`). `eliminacion_cuenta` y `soporte`
 * no cambian aquí: lo único que se corrigió en ellos (la tabla «Qué se elimina y qué se conserva» de
 * `sitio.eliminar_cuenta.datos`) queda fuera del contenido versionado — lo lee la plantilla en vivo desde
 * `lang/es/sitio.php` (ver el docblock de `LegalDocumentosSeeder`), así que ya refleja el cambio sin necesitar
 * una versión nueva.
 *
 * Reutiliza los casos de uso del editor del panel (`GuardarBorradorDeDocumento`, `PublicarVersionDeDocumento`,
 * ADR 0099 punto 7) en vez de insertar filas a mano: la numeración de versión (`AAAA-N`) y la inmutabilidad de lo
 * publicado quedan en un solo lugar.
 *
 * Solo actúa sobre un documento que YA tiene una versión publicada (una base sin `LegalDocumentosSeeder` corrido
 * todavía no tiene nada que corregir aquí: su primera siembra nace directo con el texto ya corregido de
 * `lang/es/legal.php` y `lang/es/sitio.php`). Idempotente: si ya existe una versión publicada cuyo contenido es
 * igual al nuevo, no crea otra.
 *
 * `down()` retira la versión que esta migración publicó — identificada por ser la de mayor id entre las
 * publicadas de cada documento con `publicada_por = 0` (sin autor del panel: `PublicarVersionDeDocumento` exige
 * un `int`, y una migración no tiene una cuenta de panel que firme) y `vigente_desde` de hoy. Asume que nadie
 * publicó una versión nueva de estos documentos entre el `up()` y el `down()`, igual que cualquier migración de
 * datos de este tipo.
 */
return new class extends Migration
{
    private const DOCUMENTOS = ['terminos', 'privacidad', 'preguntas_frecuentes'];

    public function up(): void
    {
        Lang::setLocale('es');

        foreach (self::DOCUMENTOS as $clave) {
            $documento = LegDocumento::query()->where('clave', $clave)->first();

            if ($documento === null || ! $documento->versiones()->publicadas()->exists()) {
                continue;
            }

            $contenidoNuevo = $this->contenidoDe($clave);
            $vigente = $documento->versiones()->publicadas()->orderByDesc('publicada_en')->orderByDesc('id')->first();

            if ($vigente !== null && $vigente->contenido === $contenidoNuevo) {
                continue;
            }

            $borrador = (new GuardarBorradorDeDocumento)->ejecutar($clave, $contenidoNuevo);
            (new PublicarVersionDeDocumento)->ejecutar($borrador->id, 0);
        }
    }

    public function down(): void
    {
        foreach (self::DOCUMENTOS as $clave) {
            $documento = LegDocumento::query()->where('clave', $clave)->first();

            if ($documento === null) {
                continue;
            }

            LegVersion::query()
                ->where('documento_id', $documento->id)
                ->where('publicada_por', 0)
                ->whereDate('vigente_desde', now()->toDateString())
                ->orderByDesc('id')
                ->first()
                ?->delete();
        }
    }

    /** @return array<string, mixed> */
    private function contenidoDe(string $clave): array
    {
        if (in_array($clave, ['terminos', 'privacidad'], true)) {
            /** @var array<string, mixed> $lang */
            $lang = Lang::get("legal.{$clave}");

            return [
                'titulo' => $lang['titulo'],
                'titulo_pestana' => $lang['titulo_pestana'] ?? null,
                'introduccion' => $lang['introduccion'] ?? [],
                'secciones' => $lang['secciones'] ?? [],
            ];
        }

        // preguntas_frecuentes: mismo armado que LegalDocumentosSeeder.
        return [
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
        ];
    }
};
