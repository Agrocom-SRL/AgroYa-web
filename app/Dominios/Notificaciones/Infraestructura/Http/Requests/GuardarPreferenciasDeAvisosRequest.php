<?php

namespace App\Dominios\Notificaciones\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `PUT /api/preferencias/avisos`: el interruptor general y/o un mapa `categoria => bool`. Que las categorías
 * existan y sean del rol de la cuenta lo valida el controlador, que es quien conoce el rol del token.
 */
final class GuardarPreferenciasDeAvisosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'general' => ['sometimes', 'boolean'],
            'categorias' => ['sometimes', 'array'],
            'categorias.*' => ['boolean'],
            'silencio' => ['sometimes', 'array'],
            'silencio.activo' => ['sometimes', 'boolean'],
            'silencio.desde' => ['sometimes', 'date_format:H:i', 'different:silencio.hasta'],
            'silencio.hasta' => ['sometimes', 'date_format:H:i'],
        ];
    }
}
