<?php

namespace App\Dominios\Flota\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `POST /api/proveedores/drones/{id}/fotos`: solo el archivo (ADR 0091). Un `tipo` que manda una app
 * anterior se ignora: no se valida ni se guarda.
 */
final class SubirFotoDeDronRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'archivo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('seguimiento.evidencia_max_kb', 300)],
        ];
    }
}
