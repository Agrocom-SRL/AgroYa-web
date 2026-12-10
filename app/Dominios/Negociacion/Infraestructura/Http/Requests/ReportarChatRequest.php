<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Requests;

use App\Dominios\Negociacion\Dominio\MotivoDeReporte;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /api/mensajes/{id}/reportar` y de `POST /api/solicitudes/{id}/chat/reportar`. */
final class ReportarChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'in:'.implode(',', MotivoDeReporte::valores())],
            'detalle' => ['nullable', 'string', 'max:280'],
            'consentimiento' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('negociacion.campos');
    }
}
