<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Aplicacion\IniciarVerificacionDeCelular;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `POST /api/verificacion-celular/firebase`: el ID token de Firebase Phone Auth y la app (ADR 0087, paso 3). */
final class CanjearTokenDeFirebaseRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'firebase_id_token' => ['required', 'string', 'max:4096'],
            'app' => ['required', 'string', Rule::in(IniciarVerificacionDeCelular::APPS)],
        ];
    }
}
