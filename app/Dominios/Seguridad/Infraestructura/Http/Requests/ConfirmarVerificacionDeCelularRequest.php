<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** `POST /api/verificacion-celular/confirmar`: la verificación y el código de 6 dígitos (ADR 0082). */
final class ConfirmarVerificacionDeCelularRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'verificacion_id' => ['required', 'string', 'max:64'],
            'codigo' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }
}
