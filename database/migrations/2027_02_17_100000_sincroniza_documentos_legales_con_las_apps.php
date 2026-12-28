<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Publica una versión nueva de los términos, la política de privacidad y la página de eliminación de cuenta con lo
 * que hacen hoy las apps y el panel (decisión del dueño del 2026-12-28): fotos del avance y cierre por el
 * administrador (ADR 0104), aprobación con documentos o fotos del dron pendientes (ADR 0103), mapa visible sin
 * aprobación (ADR 0094), cédula por los dos lados (ADR 0098) y cultivo y obstáculos en la solicitud.
 *
 * Igual que `2027_02_14_100000`: parte de la versión vigente de cada documento y cambia solo `FRASES`, para conservar
 * lo que un administrador haya editado. Una frase que ya no está tal cual no se toca. Con un borrador abierto no hace
 * nada en ese documento y lo deja en el log. Sin una versión publicada tampoco actúa: la primera siembra ya nace con
 * el texto corregido.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> Por documento: frase anterior => frase nueva. */
    private const FRASES = [
        'terminos' => [
            'y una foto de tu cédula de identidad. Cada cuenta' => 'y fotos de tu cédula de identidad, por los dos lados. Cada cuenta',
            'Mientras no estés aprobado, la app no te muestra el mapa de solicitudes ni te deja ofertar.' => 'Mientras no estés aprobado puedes ver el mapa de solicitudes, pero no ofertar.',
            'puede aprobar tu cuenta aunque falten algunos documentos. En ese caso la app te dice cuáles faltan y te recuerda' => 'puede aprobar tu cuenta aunque falten algunos documentos o las fotos del dron, que no son obligatorias para trabajar. Si faltan documentos, la app te dice cuáles y te recuerda',
            'la solicitud queda adjudicada con ese precio. El precio acordado' => 'la solicitud queda adjudicada con ese precio y la app la muestra como «Trabajo en marcha». El precio acordado',
            'el operador lo marca como terminado en la app. Desde ese momento el chat' => 'el operador lo marca como terminado en la app. Si no lo marca, puede hacerlo un administrador de :titular, con un motivo que ven las dos partes. Desde ese momento el chat',
            'La app no registra el avance del trabajo en el lote, no recibe fotos de avance y no sigue ni muestra la ubicación del operador' => 'El operador puede subir fotos del avance del trabajo para que el cliente las vea. La app no mide el avance en el lote y no sigue ni muestra la ubicación del operador',
            ':titular conserva los mensajes y las fotos del chat, y el registro de la adjudicación' => ':titular conserva los mensajes y las fotos del chat, las fotos del avance del trabajo y el registro de la adjudicación',
        ],
        'privacidad' => [
            'la selfie que tomas con la cámara de la app y la foto de tu documento.' => 'la selfie que tomas con la cámara de la app y las fotos de tu cédula de identidad, por los dos lados.',
            'las hectáreas, el cultivo, el departamento, la provincia y el municipio, los accesos, las observaciones, los colindantes sensibles y las fotos del terreno.' => 'las hectáreas, el departamento, la provincia y el municipio, los accesos, los colindantes sensibles y las fotos del terreno; y, en cada solicitud, el cultivo, los obstáculos del terreno y las observaciones.',
            'El chat de cada trabajo: los mensajes de texto y las fotos que intercambian el cliente y el operador adjudicado.' => 'El chat y las fotos del avance de cada trabajo: los mensajes de texto y las fotos que intercambian el cliente y el operador adjudicado, y las fotos del avance que el operador adjudicado, o alguien de su equipo, sube si quiere mientras el trabajo está en curso. De cada foto del avance guardamos la imagen, sin la ubicación donde se tomó, el comentario si lo escribe, la fecha y la cuenta que la subió.',
            'el resultado de cada trabajo: inicio, reprogramaciones,' => 'el resultado de cada trabajo: inicio, fotos del avance, reprogramaciones,',
            'las hectáreas, el cultivo, los accesos, las observaciones y las fotos del terreno, para decidir su precio' => 'las hectáreas, el cultivo, los obstáculos, los accesos, las observaciones y las fotos del terreno, para decidir su precio',
            'Los mensajes y las fotos del chat los ven el cliente y el operador adjudicado. El personal' => 'Los mensajes y las fotos del chat, y las fotos del avance, los ven el cliente y el operador de ese trabajo, también después de terminar. Las fotos del avance las ve además, en el panel, el personal autorizado de :titular. El personal',
            'tu foto de perfil y las fotos que envías por el chat. La app' => 'tu foto de perfil, las fotos que envías por el chat y, si eres operador, las fotos del avance del trabajo. La app',
            'Los mensajes y las fotos del chat de un trabajo, y el texto de sus reclamos, se borran' => 'Los mensajes y las fotos del chat de un trabajo, las fotos de su avance y el texto de sus reclamos se borran',
            'y vence el plazo para abrir un reclamo, o de que vence la apelación' => 'y vencen los plazos para calificar y para abrir un reclamo, o de que vence la apelación',
            'el texto que escribiste y las fotos que enviaste se borran en ese momento; los mensajes de la otra parte siguen' => 'el texto que escribiste, las fotos que enviaste y las fotos del avance que subiste se borran en ese momento; los mensajes y las fotos de la otra parte siguen',
            'si no tienes otra cuenta; el texto que escribiste en el chat' => 'si no tienes otra cuenta; las fotos del avance que subiste; el texto que escribiste en el chat',
        ],
        'eliminacion_cuenta' => [
            'Tienes un servicio adjudicado: finalízalo si eres el cliente; si eres operador, rescíndelos todos de una sola vez' => 'Tienes un trabajo en marcha: si eres el cliente, espera a que el operador lo marque como terminado o rescíndelo; si eres operador, márcalo como terminado cuando acabes o rescinde todos de una sola vez',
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
