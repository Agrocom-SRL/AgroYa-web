<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Dominio\TipoDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `PUT /api/cuenta/datos` (ADR 0088): la edición única lleva todos los datos editables. Si queda o no la edición lo decide el
 * caso de uso, no esta validación de forma.
 */
final class EditarDatosPersonalesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'nombres' => ['required', 'string', 'min:2', 'max:80'],
            'apellidos' => ['required', 'string', 'min:2', 'max:80'],
            'documento_identidad' => ['required', 'array:tipo,numero'],
            'documento_identidad.tipo' => ['required', 'string', Rule::enum(TipoDocumento::class)],
            'documento_identidad.numero' => ['required', 'string', 'min:4', 'max:20', 'regex:/^[\pL\pN .\-]+$/u'],
        ];
    }
}
