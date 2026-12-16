<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** `POST /api/cuenta/correo/verificacion`: el correo nuevo o el actual que la cuenta quiere verificar (ADR 0087, paso 4). */
final class SolicitarVerificacionDeCorreoRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'correo' => ['required', 'string', 'email:rfc', 'max:150'],
        ];
    }

    public function correo(): string
    {
        return mb_strtolower(trim((string) $this->validated('correo')));
    }
}
