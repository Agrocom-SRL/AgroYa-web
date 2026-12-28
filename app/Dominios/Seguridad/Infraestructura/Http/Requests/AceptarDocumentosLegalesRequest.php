<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\AceptacionesDeCuentaController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /api/cuenta/aceptaciones` ({@see AceptacionesDeCuentaController}): las versiones que la app mostró. Que falten o
 * no sean las vigentes lo decide el contrato de aceptaciones: solo importa si la cuenta todavía debe aceptar.
 */
final class AceptarDocumentosLegalesRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'terminos_version' => ['sometimes', 'nullable', 'string', 'max:20'],
            'privacidad_version' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}
