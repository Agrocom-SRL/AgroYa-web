<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Publica una versión nueva de los términos (decisión del dueño del 2026-12-28): cada trabajo se rige por la versión que
 * estaba publicada el día en que se adjudicó. Antes decía «la versión que aceptaste», y cada cuenta acepta una sola vez
 * (ADR 0108). La fecha sale de `sol_solicitudes_servicio.adjudicada_en` y la versión, de `leg_versiones.publicada_en`.
 *
 * Igual que `2027_02_19_100000_publica_la_aceptacion_unica_en_los_documentos_legales`: parte de la versión vigente y cambia solo
 * `FRASES`, para conservar lo que un administrador haya editado. Con un borrador abierto no hace nada y lo deja en el
 * log. Sin una versión publicada tampoco actúa: la primera siembra ya nace corregida.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> Por documento: frase anterior => frase nueva. */
    private const FRASES = [
        'terminos' => [
            'Lo ya adjudicado antes del cambio se rige por la versión que aceptaste, salvo que la nueva sea más favorable para ti.' => 'Cada trabajo se rige por la versión que estaba publicada el día en que se adjudicó, salvo que la nueva sea más favorable para ti.',
        ],
    ];

    public function up(): void
    {
        foreach (array_keys(self::FRASES) as $clave) {
            $documento = LegDocumento::query()->where('clave', $clave)->first();
            $vigente = $documento?->versiones()->publicadas()->orderByDesc('publicada_en')->orderByDesc('id')->first();

            if ($documento === null || $vigente === null) {
                continue;
            }

            $contenido = $this->corregir($clave, $vigente->contenido);

            if ($contenido === $vigente->contenido) {
                continue;
            }

            if ($documento->versiones()->borradores()->exists()) {
                Log::warning("Documento legal «{$clave}» sin actualizar: hay un borrador abierto. Actualiza las frases en Panel › Organización › Legal y publícalo.");

                continue;
            }

            $borrador = (new GuardarBorradorDeDocumento)->ejecutar($clave, $contenido);
            (new PublicarVersionDeDocumento)->ejecutar($borrador->id, 0);
        }
    }

    /** Retira la versión vigente de cada documento solo si es la que publicó `up()`: la anterior con las frases cambiadas. */
    public function down(): void
    {
        foreach (array_keys(self::FRASES) as $clave) {
            $publicadas = LegDocumento::query()->where('clave', $clave)->first()
                ?->versiones()->publicadas()->orderByDesc('publicada_en')->orderByDesc('id')->limit(2)->get();

            $vigente = $publicadas?->get(0);
            $anterior = $publicadas?->get(1);

            if ($vigente === null || $anterior === null || $vigente->publicada_por !== 0) {
                continue;
            }

            if ($vigente->contenido !== $anterior->contenido && $vigente->contenido === $this->corregir($clave, $anterior->contenido)) {
                $vigente->delete();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $contenido
     * @return array<string, mixed>
     */
    private function corregir(string $clave, array $contenido): array
    {
        array_walk_recursive($contenido, function (mixed &$valor) use ($clave): void {
            if (is_string($valor)) {
                $valor = strtr($valor, self::FRASES[$clave]);
            }
        });

        return $contenido;
    }
};
