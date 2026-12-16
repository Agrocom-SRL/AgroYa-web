<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** `POST /api/cuenta/correo/verificacion/confirmar`: el mismo correo al que se pidió el código y el código (ADR 0087, paso 4). */
final class ConfirmarVerificacionDeCorreoRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'correo' => ['required', 'string', 'email:rfc', 'max:150'],
            'codigo' => ['required', 'string', 'max:10'],
        ];
    }

    public function correo(): string
    {
        return mb_strtolower(trim((string) $this->validated('correo')));
    }
}
