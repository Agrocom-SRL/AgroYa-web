<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /api/verificacion-celular/iniciar`: el correo a verificar y la app que lo pide (ADR 0089). Un `telefono` o
 * `canal: sms` no se validan: el controlador los responde siempre con `422 canal_no_disponible`, el mismo cuerpo.
 */
final class IniciarVerificacionDeCelularRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        if ($this->pideSms()) {
            return [];
        }

        return [
            'correo' => ['required', 'string', 'email', 'max:255'],
            'canal' => ['nullable', 'string', Rule::in(['correo'])],
            'app' => ['required', 'string', Rule::in(['cliente', 'proveedor'])],
        ];
    }

    /** El SMS se retiró (ADR 0089): llegó un celular o `canal: sms`. */
    public function pideSms(): bool
    {
        return $this->filled('telefono') || $this->input('canal') === 'sms';
    }
}
