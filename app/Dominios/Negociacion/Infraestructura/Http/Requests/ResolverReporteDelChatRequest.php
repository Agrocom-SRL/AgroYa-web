<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Requests;

use App\Dominios\Negociacion\Dominio\ResolucionDeReporte;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /panel/reportes-chat/{reporte}/resolver`: la decisión y su motivo, que es obligatorio. */
final class ResolverReporteDelChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'resolucion' => ['required', 'string', 'in:'.implode(',', ResolucionDeReporte::valores())],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('negociacion.campos');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'motivo.required' => __('negociacion.panel.error_motivo_requerido'),
            'motivo.min' => __('negociacion.panel.error_motivo_corto'),
            'motivo.max' => __('negociacion.panel.error_motivo_largo'),
        ];
    }
}
