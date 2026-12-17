<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `POST /api/verificacion-celular/iniciar`: el correo a verificar y la app que lo pide (ADR 0089: el único canal es el correo). */
final class IniciarVerificacionDeCelularRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'correo' => ['required', 'string', 'email', 'max:255'],
            'canal' => ['nullable', 'string', Rule::in(['correo'])],
            'app' => ['required', 'string', Rule::in(['cliente', 'proveedor'])],
        ];
    }
}
