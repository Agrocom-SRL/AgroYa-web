<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\AceptacionesDeCuentaController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /api/cuenta/aceptaciones`: la ruta se retiró (2026-12-22) y ya no hace nada ({@see AceptacionesDeCuentaController}).
 * Lo que una app instalada todavía mande en estos dos campos se recibe y se ignora, sin exigirlo ni validarlo.
 */
final class AceptarDocumentosLegalesRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'terminos_version' => ['sometimes', 'string', 'max:20'],
            'privacidad_version' => ['sometimes', 'string', 'max:20'],
        ];
    }
}
