<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pedir un código a la cuenta con sesión (verificar el teléfono, eliminar la cuenta): el canal lo elige la persona. */
final class SolicitarCodigoRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'canal' => ['required', 'string', Rule::in(['whatsapp', 'sms', 'correo'])],
        ];
    }
}
