<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Publica una versión nueva de los términos y de la política de privacidad (decisiones del dueño del 2026-12-28): la app
 * no vuelve a pedir la aceptación ni el servidor guarda la constancia (enmienda del 2026-12-22 al ADR 0077; las tiendas
 * no lo exigen, `docs/politicas/tiendas-y-privacidad.md` 1.9), quién ve la propiedad (ADR 0094), los colindantes
 * sensibles en las observaciones, la regla de conducta en las fotos del avance y el chat abierto durante un reclamo.
 *
 * Igual que `2027_02_17_100000`: parte de la versión vigente y cambia solo `FRASES`, para conservar lo que un
 * administrador haya editado. Una frase que ya no está tal cual no se toca. Con un borrador abierto no hace nada en ese
 * documento y lo deja en el log. Sin una versión publicada tampoco actúa: la primera siembra ya nace corregida.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> Por documento: frase anterior => frase nueva. */
    private const FRASES = [
        'terminos' => [
            'de la política de privacidad. :titular guarda qué versión aceptaste, con su fecha, como prueba de tu aceptación.' => 'de la política de privacidad.',
            'Si estos documentos cambian, publicamos la nueva versión con su fecha de vigencia (ver «Cambios en estos términos»). Cuando cambie la versión de estos términos o de la política de privacidad, la app te pedirá aceptarla antes de seguir usando el servicio; si no la aceptas, no podrás continuar.' => 'Si estos documentos cambian, publicamos la nueva versión con su fecha de vigencia. No te pediremos aceptarla de nuevo en la app. Cómo avisamos los cambios está en «Cambios en estos términos».',
            'Cuando cambie una versión, la app te pedirá aceptarla antes de seguir; tu aceptación queda guardada con su versión y su fecha. Si no estás de acuerdo' => 'No te pediremos aceptar la nueva versión en la app. Si no estás de acuerdo',
            'Desde ese momento el chat queda solo para leer y se abre el plazo' => 'Desde ese momento el chat queda solo para leer, salvo mientras haya un reclamo abierto, y se abre el plazo',
            '(apiarios, cultivos orgánicos, viviendas, fuentes de agua) y el operador los ve antes de ofertar.' => '(apiarios, cultivos orgánicos, viviendas, fuentes de agua) en las observaciones de la solicitud, y el operador las ve antes de ofertar.',
            'Las fotos que envías por el chat no deben mostrar' => 'Las fotos que envías por el chat y las del avance del trabajo no deben mostrar',
        ],
        'privacidad' => [
            'para acreditar que eres mayor de 18 años solo guardamos que marcaste la casilla «Soy mayor de 18 años» y cuándo lo hiciste.' => 'al registrarte declaras que eres mayor de 18 años con la casilla «Soy mayor de 18 años», y hoy no guardamos esa declaración.',
            'los accesos, los colindantes sensibles y las fotos del terreno; y, en cada solicitud, el cultivo, los obstáculos del terreno y las observaciones.' => 'los accesos y las fotos del terreno; y, en cada solicitud, el cultivo, los obstáculos del terreno y las observaciones, donde declaras los colindantes sensibles.',
            'a soporte; la versión y la fecha de los términos y la privacidad que aceptaste; la dirección IP' => 'a soporte; la dirección IP',
            'Mostrar las solicitudes a los operadores habilitados,' => 'Mostrar las solicitudes a los operadores registrados,',
            'Antes de ofertar, los operadores habilitados ven' => 'Antes de ofertar, los operadores registrados, incluso los que siguen en revisión, ven',
            'La ven los operadores habilitados antes de ofertar, sin saber quién eres,' => 'La ven los operadores registrados antes de ofertar, incluso los que siguen en revisión, sin saber quién eres,',
            'La prueba de que aceptaste los términos y la privacidad (versión, fecha y app) y la fecha en que declaraste ser mayor de edad se conservan sin el identificador de tu dispositivo y se borran 36 meses después de ejecutar la eliminación de tu cuenta.' => 'Hoy no guardamos qué versión de los términos y la privacidad aceptaste ni cuándo declaraste ser mayor de edad. Si tu cuenta es de cuando sí lo guardábamos, conservamos ese registro (versión, fecha y app), sin plazo de borrado automático; al eliminar tu cuenta se le quita el identificador de tu dispositivo.',
            'los colindantes, el municipio y la comunidad; tus nombres' => 'los colindantes, el municipio y la comunidad; las observaciones de tus solicitudes; tus nombres',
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
