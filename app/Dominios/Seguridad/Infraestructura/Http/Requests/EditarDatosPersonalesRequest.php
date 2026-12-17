<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `PUT /api/cuenta/datos` (ADR 0093): edición parcial, al menos un campo. Si la cuenta puede cambiar cada dato directo o
 * necesita una solicitud lo decide el caso de uso, no esta validación de forma. El correo no se acepta aquí.
 */
final class EditarDatosPersonalesRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        ReglasDeContacto::documentoConTipoPorDefecto($this, 'documento_identidad');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'nombres' => ['required_without_all:apellidos,documento_identidad,telefono', 'string', 'min:2', 'max:80'],
            'apellidos' => ['sometimes', 'string', 'min:2', 'max:80'],
            ...ReglasDeContacto::reglasDocumentoDeIdentidad('documento_identidad', false),
            'telefono' => ['sometimes', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
        ];
    }
}
