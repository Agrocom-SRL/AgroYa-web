<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Dominio\TipoDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /api/cuenta/datos/solicitudes` (ADR 0088): el motivo y al menos uno de los datos propuestos. Si procede la solicitud lo
 * decide el caso de uso.
 */
final class SolicitarCambioDeDatosRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
            'datos' => ['required', 'array:nombres,apellidos,documento_identidad', 'min:1'],
            'datos.nombres' => ['sometimes', 'string', 'min:2', 'max:80'],
            'datos.apellidos' => ['sometimes', 'string', 'min:2', 'max:80'],
            'datos.documento_identidad' => ['sometimes', 'array:tipo,numero'],
            'datos.documento_identidad.tipo' => ['required_with:datos.documento_identidad', 'string', Rule::in(TipoDocumento::aceptadosEnAltas())],
            'datos.documento_identidad.numero' => ['required_with:datos.documento_identidad', 'string', 'min:4', 'max:20', 'regex:/^[\pL\pN .\-]+$/u'],
        ];
    }
}
