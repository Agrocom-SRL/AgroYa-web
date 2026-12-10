<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /api/cuenta/aceptaciones` (ADR 0077): las versiones de los términos y de la privacidad que la app mostró. Que
 * sean las vigentes lo decide el contrato de aceptaciones, no esta validación de forma.
 */
final class AceptarDocumentosLegalesRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'terminos_version' => ['required', 'string', 'max:20'],
            'privacidad_version' => ['required', 'string', 'max:20'],
        ];
    }
}
