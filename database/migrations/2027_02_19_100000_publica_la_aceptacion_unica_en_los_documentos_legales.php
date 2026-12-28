<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Publica una versión nueva de los términos y de la política de privacidad con la aceptación única (ADR 0108): se acepta
 * una sola vez, al registrarse o en el primer ingreso si la cuenta la creó otra persona, y se guarda la versión y la
 * fecha mientras exista la cuenta. No toca ninguna cuenta ni borra datos.
 *
 * Igual que `2027_02_18_100000_ajusta_documentos_legales_a_las_tiendas`: parte de la versión vigente y cambia solo
 * `FRASES`, para conservar lo que un administrador haya editado. Con un borrador abierto no hace nada en ese documento y
 * lo deja en el log. Sin una versión publicada tampoco actúa: la primera siembra ya nace corregida.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> Por documento: frase anterior => frase nueva. */
    private const FRASES = [
        'terminos' => [
            'Al registrarte aceptas la versión vigente de estos términos y de la política de privacidad.' => 'Aceptas estos términos y la política de privacidad una sola vez: al registrarte en la app o, si otra persona creó tu cuenta (:titular o la empresa con la que trabajas), en tu primer ingreso a la app, antes de publicar o subir contenido. Guardamos la versión que aceptaste y la fecha mientras exista tu cuenta.',
        ],
        'privacidad' => [
            'Hoy no guardamos qué versión de los términos y la privacidad aceptaste ni cuándo declaraste ser mayor de edad. Si tu cuenta es de cuando sí lo guardábamos, conservamos ese registro (versión, fecha y app), sin plazo de borrado automático; al eliminar tu cuenta se le quita el identificador de tu dispositivo.' => 'Guardamos la versión de los términos y de la política de privacidad que aceptaste, la fecha y la app que usaste, mientras exista tu cuenta. Al eliminarla, ese registro se borra con ella.',
            'a soporte; la dirección IP' => 'a soporte; la versión de los términos y de la política de privacidad que aceptaste, la fecha y la app que usaste; la dirección IP',
            'Al registrarte aceptas la versión vigente. Cuando la política cambia' => 'Aceptas esta política una sola vez: al registrarte en la app o, si otra persona creó tu cuenta, en tu primer ingreso. Cuando la política cambia',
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
