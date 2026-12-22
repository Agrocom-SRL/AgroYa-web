<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Lang;

/**
 * Corrige, en `terminos` y `privacidad`, el texto que seguía pidiendo o revisando cosas que la app de hoy no pide
 * ni revisa (decisión del dueño del 2026-12-22): «licencia o habilitación», «registros o matrículas» y «seguros»
 * del operador no son un requisito de aprobación de la cuenta (el catálogo real, `RequisitosDocumentales`, solo
 * pide selfie y cédula de identidad para la persona, y `FotosObligatorias` pide al menos una foto aprobada del
 * dron; `flo_drones` no tiene número de serie, año ni licencia desde el ADR 0090). También retira «operadores
 * propios», «operadores independientes» y «dueños de drones» como si fueran tipos de cuenta: hoy solo hay cliente
 * y operador, y el operador es una persona responsable de uno o varios drones.
 *
 * La obligación general del operador de contar con los permisos que la ley le exija para volar y aplicar
 * productos no se retira (sigue en «Responsabilidades de cada parte»): se corrige solo que la app no es quien la
 * revisa ni la pide en el registro.
 *
 * Reutiliza los casos de uso del editor del panel (`GuardarBorradorDeDocumento`, `PublicarVersionDeDocumento`,
 * ADR 0099 punto 7), igual que la migración anterior de este mismo tipo
 * (`2027_02_11_100000_corrige_proveedor_a_operador_en_documentos_legales.php`): la numeración de versión
 * (`AAAA-N`) y la inmutabilidad de lo publicado quedan en un solo lugar.
 *
 * Solo actúa sobre un documento que YA tiene una versión publicada. Idempotente: si ya existe una versión
 * publicada cuyo contenido es igual al nuevo, no crea otra.
 *
 * `down()` retira la versión que esta migración publicó — identificada igual que la migración anterior: la de
 * mayor id entre las publicadas de cada documento con `publicada_por = 0` y `vigente_desde` de hoy. Asume que
 * nadie publicó una versión nueva de estos documentos entre el `up()` y el `down()`.
 */
return new class extends Migration
{
    private const DOCUMENTOS = ['terminos', 'privacidad'];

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
        /** @var array<string, mixed> $lang */
        $lang = Lang::get("legal.{$clave}");

        return [
            'titulo' => $lang['titulo'],
            'titulo_pestana' => $lang['titulo_pestana'] ?? null,
            'introduccion' => $lang['introduccion'] ?? [],
            'secciones' => $lang['secciones'] ?? [],
        ];
    }
};
