<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /api/cuenta/contactos` y de `PUT /api/cuenta/contactos/{id}`. */
final class GuardarContactoDeReferenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150'],
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('seguridad.contactos_referencia.campos');
    }
}
