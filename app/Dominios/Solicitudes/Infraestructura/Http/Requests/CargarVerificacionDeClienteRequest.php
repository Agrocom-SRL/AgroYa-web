<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo (multipart) de `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento`: la selfie, una imagen (JPG, PNG, WebP, HEIC, HEIF, AVIF o GIF); el documento, una imagen o un PDF (ADR 0070). Solo la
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
        return [
            'archivo' => ['required', ...FormatosDeDocumento::reglas($this->esSelfie())],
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
