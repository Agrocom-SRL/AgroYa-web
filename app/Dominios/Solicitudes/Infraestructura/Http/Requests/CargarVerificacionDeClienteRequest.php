<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo (multipart) de `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento`: la selfie, una imagen (JPG, PNG, WebP, HEIC, HEIF, AVIF o GIF); el documento, una imagen o un PDF (ADR 0070),
 * con los mismos formatos y límites que la cédula del operador. El documento declara qué lado de la cédula es (`tipo`: `cedula_anverso` o `cedula_reverso`, ADR 0098);
 * la licencia de conducir y el pasaporte ya no se aceptan. Solo la selfie trae además cuándo se tomó con la cámara (`capturada_en`); el servidor decide si es reciente.
 */
final class CargarVerificacionDeClienteRequest extends FormRequest
{
    /** Los lados de la cédula que sube el cliente por `PUT /api/verificacion/documento` (ADR 0098). */
    public const array TIPOS_DE_DOCUMENTO = [TipoDocumento::CedulaAnverso->value, TipoDocumento::CedulaReverso->value];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tipo' => $this->esSelfie() ? ['exclude'] : ['required', 'string', Rule::in(self::TIPOS_DE_DOCUMENTO)],
            'archivo' => ['required', ...FormatosDeDocumento::reglas($this->esSelfie())],
            'capturada_en' => [$this->esSelfie() ? 'required' : 'nullable', 'date'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['tipo' => __('proveedores.campos.tipo'), 'archivo' => __('proveedores.campos.archivo'), 'capturada_en' => __('solicitudes.verificacion.campo_capturada_en')];
    }

    private function esSelfie(): bool
    {
        return $this->route()?->getName() === 'api.verificacion.selfie';
    }
}
