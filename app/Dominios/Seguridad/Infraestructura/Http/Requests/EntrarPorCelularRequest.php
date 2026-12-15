<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `POST /api/sesion/por-celular`: el token de la verificación del celular y el dispositivo (ADR 0082, etapa 2). */
final class EntrarPorCelularRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'token_de_verificacion' => ['required', 'string', 'max:255'],
            // La app con la que se verificó el celular; `operador` se normaliza a `proveedor`, igual que en `/api/auth/token`.
            'app' => ['required', 'string', Rule::in(['cliente', 'proveedor', 'operador'])],
            'uuid_dispositivo' => ['required', 'uuid'],
            'nombre_dispositivo' => ['nullable', 'string', 'max:80'],
            'role_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
