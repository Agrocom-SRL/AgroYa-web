<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo (multipart) de `POST /api/proveedores/documentos` y del alta de un
 * Selfie (solo imagen) y cédula de identidad anverso y reverso (imagen o PDF; las tres obligatorias, ADR 0054
 * y 0070). Un solo archivo por petición, hasta `proveedores.documento_max_kb`.
 *
 * `vence_en` sigue siendo un campo aceptado (no rompe a la app instalada que todavía lo manda), pero se ignora
 * para toda cuenta: la cédula de identidad no vence (ADR 0100, punto 15 y fase F-G). Queda obsoleto en esta ruta.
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
