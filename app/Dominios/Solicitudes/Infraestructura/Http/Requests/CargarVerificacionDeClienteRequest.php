<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo (multipart) de `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento`: una foto JPG, PNG o WebP. Solo la
 * selfie trae además cuándo se tomó con la cámara (`capturada_en`); el servidor decide si es reciente.
 */
final class CargarVerificacionDeClienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $extensiones = implode(',', (array) config('proveedores.documento_extensiones'));

        return [
            'archivo' => ['required', 'file', 'mimes:'.$extensiones, 'max:'.(int) config('proveedores.documento_max_kb')],
            'capturada_en' => [$this->esSelfie() ? 'required' : 'nullable', 'date'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['archivo' => __('proveedores.campos.archivo'), 'capturada_en' => __('solicitudes.verificacion.campo_capturada_en')];
    }

    private function esSelfie(): bool
    {
        return $this->route()?->getName() === 'api.verificacion.selfie';
    }
}
