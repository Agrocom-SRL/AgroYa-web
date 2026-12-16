<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** `POST /api/cuenta/telefono/verificacion/firebase`: el ID token de Firebase Phone Auth (ADR 0087, paso 4). */
final class VerificarTelefonoConFirebaseRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'firebase_id_token' => ['required', 'string', 'max:4096'],
        ];
    }
}
