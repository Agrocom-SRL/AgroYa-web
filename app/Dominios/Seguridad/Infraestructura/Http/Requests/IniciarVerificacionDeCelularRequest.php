<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /api/verificacion-celular/iniciar`: el celular o el correo a verificar (exactamente uno), el canal opcional y la
 * app que lo pide (ADR 0082 y 0087). El canal tiene que corresponder al destino: `sms` con `telefono`, `correo` con `correo`.
 */
final class IniciarVerificacionDeCelularRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'telefono' => ['required_without:correo', 'prohibits:correo', 'nullable', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
            'correo' => ['required_without:telefono', 'nullable', 'string', 'email', 'max:255'],
            'canal' => ['nullable', 'string', Rule::in(['sms', 'correo']), Rule::when($this->filled('telefono'), [Rule::in(['sms'])]), Rule::when($this->filled('correo'), [Rule::in(['correo'])])],
            'app' => ['required', 'string', Rule::in(['cliente', 'proveedor'])],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['telefono' => 'teléfono'];
    }
}
