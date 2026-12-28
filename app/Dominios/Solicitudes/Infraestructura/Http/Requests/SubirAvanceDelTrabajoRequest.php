<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use App\Dominios\Solicitudes\Aplicacion\GestionarAvancesDelTrabajo;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo (multipart) de `POST /api/solicitudes/{id}/avances`: los formatos y el tope de las fotos del dron y del terreno, sin PDF. */
final class SubirAvanceDelTrabajoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'uuid_cliente' => ['required', 'uuid'],
            'archivo' => ['required', ...FormatosDeDocumento::reglasDeFoto()],
            'comentario' => ['nullable', 'string', 'max:'.GestionarAvancesDelTrabajo::LIMITE_COMENTARIO],
        ];
    }
}
