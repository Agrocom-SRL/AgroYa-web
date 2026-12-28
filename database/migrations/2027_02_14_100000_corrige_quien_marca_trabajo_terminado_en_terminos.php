<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Publica una versión nueva de los términos donde «Trabajo terminado» lo marca el operador y no el cliente, y el
 * chat queda solo para leer desde ese momento (ADR 0102, decisión del dueño del 2026-12-28).
 *
 * A diferencia de las correcciones anteriores (`2027_02_11_100000` y `2027_02_12_100000`), no publica el texto
 * completo de `lang/es/legal.php`: parte de la versión vigente y cambia solo las tres frases de `FRASES`, para
 * conservar lo que un administrador haya editado en el panel. Si una frase ya no está tal cual, no se toca.
 *
 * Si hay un borrador abierto no hace nada y lo deja en el log: un documento tiene un solo borrador y publicar
 * desde aquí pisaría el del administrador, que corrige las frases y publica desde Panel › Organización › Legal.
 * Tampoco actúa sin una versión publicada: la primera siembra ya nace con el texto corregido.
 */
return new class extends Migration
{
    private const FRASES = [
        'Cuando el cliente marca el servicio como terminado, el monto final' => 'Cuando el operador marca el trabajo como terminado, el monto final',
        'Cuando el servicio termina, el cliente lo marca como terminado en la app, y desde ese momento se abre el plazo para calificar y, si hace falta, para reclamar.' => 'Cuando el trabajo termina, el operador lo marca como terminado en la app. Desde ese momento el chat queda solo para leer y se abre el plazo para calificar y, si hace falta, para reclamar.',
        'Una vez que el cliente marca el servicio como terminado ya no se rescinde' => 'Una vez que el operador marca el trabajo como terminado ya no se rescinde',
    ];

    public function up(): void
    {
        $documento = LegDocumento::query()->where('clave', 'terminos')->first();
        $vigente = $documento?->versiones()->publicadas()->orderByDesc('publicada_en')->orderByDesc('id')->first();

        if ($documento === null || $vigente === null) {
            return;
        }

        $contenido = $this->corregir($vigente->contenido);

        if ($contenido === $vigente->contenido) {
            return;
        }

        if ($documento->versiones()->borradores()->exists()) {
            Log::warning('Términos sin corregir: hay un borrador abierto. Corrige quién marca «Trabajo terminado» en Panel › Organización › Legal y publícalo.');

            return;
        }

        $borrador = (new GuardarBorradorDeDocumento)->ejecutar('terminos', $contenido);
        (new PublicarVersionDeDocumento)->ejecutar($borrador->id, 0);
    }

    /** Retira la versión vigente solo si es la que publicó `up()`: la anterior con las frases cambiadas. */
    public function down(): void
    {
        $publicadas = LegDocumento::query()->where('clave', 'terminos')->first()
            ?->versiones()->publicadas()->orderByDesc('publicada_en')->orderByDesc('id')->limit(2)->get();

        $vigente = $publicadas?->get(0);
        $anterior = $publicadas?->get(1);

        if ($vigente === null || $anterior === null || $vigente->publicada_por !== 0) {
            return;
        }

        if ($vigente->contenido !== $anterior->contenido && $vigente->contenido === $this->corregir($anterior->contenido)) {
            $vigente->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $contenido
     * @return array<string, mixed>
     */
    private function corregir(array $contenido): array
    {
        array_walk_recursive($contenido, function (mixed &$valor): void {
            if (is_string($valor)) {
                $valor = strtr($valor, self::FRASES);
            }
        });

        return $contenido;
    }
};
