<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /api/terrenos/{id}/fotos`: los formatos de imagen y el tope de los documentos (`FormatosDeDocumento`, ADR 0070), sin PDF. */
final class SubirFotoDeTerrenoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'archivo' => ['required', ...FormatosDeDocumento::reglasDeFoto()],
            'descripcion' => ['nullable', 'string', 'max:140'],
        ];
    }
}
