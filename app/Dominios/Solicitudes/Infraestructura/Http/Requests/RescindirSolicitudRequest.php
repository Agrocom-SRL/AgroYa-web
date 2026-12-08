<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Solicitudes\Aplicacion\RescindirSolicitud;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /api/solicitudes/{id}/rescindir`: el motivo es obligatorio, de 10 a 500 caracteres ya recortado. */
final class RescindirSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('motivo'))) {
            $this->merge(['motivo' => trim((string) $this->input('motivo'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:'.RescindirSolicitud::MOTIVO_MIN, 'max:'.RescindirSolicitud::MOTIVO_MAX],
            'causa' => ['sometimes', 'string', 'in:propia,fuerza_mayor,incumplimiento_contraparte'],
            'version_consecuencia' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('solicitudes.campos');
    }
}
