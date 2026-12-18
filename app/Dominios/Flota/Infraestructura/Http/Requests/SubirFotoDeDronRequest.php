<?php

namespace App\Dominios\Flota\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `POST /api/proveedores/drones/{id}/fotos`: solo el archivo (ADR 0091). Un `tipo` que manda una app
 * anterior se ignora: no se valida ni se guarda. Admite los formatos de imagen y el tope de los documentos
 * (`FormatosDeDocumento`, ADR 0070): JPG, PNG, WebP, HEIC, HEIF, AVIF y GIF, sin PDF.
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
            'archivo' => ['required', ...FormatosDeDocumento::reglasDeFoto()],
        ];
    }
}
