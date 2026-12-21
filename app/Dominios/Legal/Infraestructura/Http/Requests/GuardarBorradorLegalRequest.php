<?php

namespace App\Dominios\Legal\Infraestructura\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * `POST /panel/organizacion/legal/{documento}/borrador`: el contenido del borrador llega como un único campo de
 * texto JSON (`contenido_json`) — el editor del panel es intencionalmente simple (un campo, sin un constructor de
 * secciones por campo) para esta primera versión; ver el README del PR para el detalle de lo que queda pendiente.
 * Aquí solo se exige que sea un JSON de objeto válido; la forma exacta (`titulo`, `introduccion`, `secciones`) no
 * se valida campo a campo todavía.
 */
final class GuardarBorradorLegalRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'contenido_json' => ['required', 'string'],
        ];
    }

    /** @return array<string, mixed> */
    public function contenido(): array
    {
        $decodificado = json_decode((string) $this->string('contenido_json'), true);

        if (! is_array($decodificado)) {
            throw ValidationException::withMessages(['contenido_json' => 'El contenido debe ser un JSON válido (un objeto con "titulo", "introduccion" y "secciones").']);
        }

        return $decodificado;
    }

    protected function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator): void {
            $crudo = (string) $this->string('contenido_json');

            if ($crudo !== '' && json_decode($crudo) === null && json_last_error() !== JSON_ERROR_NONE) {
                $validator->errors()->add('contenido_json', 'El contenido debe ser un JSON válido.');
            }
        });
    }
}
