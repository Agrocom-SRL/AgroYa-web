<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Publica una versión nueva de los términos, la privacidad, «Eliminar tu cuenta» y las preguntas frecuentes, con el texto
 * aprobado por el dueño (2026-12-29: solo cuentas de cliente y de operador). La vigencia es el día en que corre.
 * No envía avisos ni pide aceptar de nuevo (ADR 0108).
 *
 * El texto es la foto fija `database/datos/legal_2027_03_06.json` (la misma forma que arma `LegalDocumentosSeeder`), para
 * que un cambio posterior de `lang/es` no altere lo que publica esta migración. Los documentos cambian enteros, no por
 * frases, así que aquí no se puede conservar una edición hecha desde el panel:
 *
 * - si alguna versión publicada del documento salió del panel, el texto nuevo queda como BORRADOR, sin publicar, para que
 *   un administrador lo compare y lo publique en Panel › Organización › Legal;
 * - si ya hay un borrador abierto, no se toca nada de ese documento.
 *
 * En los dos casos queda una advertencia en el log. Sin una versión publicada no actúa: la primera siembra ya nace al día.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->textos() as $clave => $contenido) {
            $documento = LegDocumento::query()->where('clave', $clave)->first();
            $vigente = $documento?->versiones()->publicadas()->orderByDesc('publicada_en')->orderByDesc('id')->first();

            if ($documento === null || $vigente === null || $vigente->contenido == $contenido) {
                continue;
            }

            if ($documento->versiones()->borradores()->exists()) {
                Log::warning("Documento legal «{$clave}» sin actualizar: hay un borrador abierto. Revísalo en Panel › Organización › Legal y carga el texto nuevo.");

                continue;
            }

            // `publicada_por`: null es la siembra, 0 una migración, mayor que 0 una persona desde el panel.
            $editadoEnElPanel = $documento->versiones()->publicadas()->where('publicada_por', '>', 0)->exists();
            $borrador = (new GuardarBorradorDeDocumento)->ejecutar($clave, $contenido);

            if ($editadoEnElPanel) {
                Log::warning("Documento legal «{$clave}» sin publicar: se editó desde el panel. El texto nuevo quedó como borrador {$borrador->version} en Panel › Organización › Legal; compáralo y publícalo.");

                continue;
            }

            (new PublicarVersionDeDocumento)->ejecutar($borrador->id, 0);
        }
    }

    /** Retira solo lo que dejó `up()`: el borrador con este texto, o la versión vigente con este texto publicada por una migración. */
    public function down(): void
    {
        foreach ($this->textos() as $clave => $contenido) {
            $documento = LegDocumento::query()->where('clave', $clave)->first();

            if ($documento === null) {
                continue;
            }

            $borrador = $documento->versiones()->borradores()->latest('id')->first();

            if ($borrador !== null && $borrador->contenido == $contenido) {
                $borrador->delete();
            }

            $publicadas = $documento->versiones()->publicadas()->orderByDesc('publicada_en')->orderByDesc('id')->limit(2)->get();
            $vigente = $publicadas->get(0);

            if ($publicadas->count() === 2 && $vigente->publicada_por === 0 && $vigente->contenido == $contenido) {
                $vigente->delete();
            }
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function textos(): array
    {
        return json_decode((string) file_get_contents(database_path('datos/legal_2027_03_06.json')), true, flags: JSON_THROW_ON_ERROR);
    }
};
