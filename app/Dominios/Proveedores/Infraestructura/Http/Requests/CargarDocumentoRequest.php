<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo (multipart) de `POST /api/proveedores/documentos` y del alta de un
 * Selfie (solo imagen) y cédula de identidad anverso y reverso (imagen o PDF; las tres obligatorias, ADR 0054
 * y 0070); la fecha de vencimiento es opcional. Un solo archivo por petición, hasta `proveedores.documento_max_kb`.
 */
class CargarDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::in(TipoDocumento::valores())],
            'archivo' => ['required', ...FormatosDeDocumento::reglas($this->input('tipo') === TipoDocumento::Selfie->value)],
            'vence_en' => ['nullable', 'date', 'after_or_equal:today'],
            // Página del requisito (1 por defecto); el servidor rechaza una que el requisito no admite.
            'pagina' => ['nullable', 'integer', 'min:1', 'max:10'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('proveedores.campos');
    }
}
