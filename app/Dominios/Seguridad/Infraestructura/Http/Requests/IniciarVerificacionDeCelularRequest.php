<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `POST /api/verificacion-celular/iniciar`: el celular a verificar y la app que lo pide (ADR 0082). */
final class IniciarVerificacionDeCelularRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
            'app' => ['required', 'string', Rule::in(['cliente', 'proveedor'])],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['telefono' => 'teléfono'];
    }
}
