<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Consulta de `GET /api/verificacion` (ADR 0100, punto B.7): `sujeto_tipo`/`sujeto_id` son opcionales y, con una
 * cuenta de cliente, el servidor los ignora siempre (nunca un id que mande la app). `sujeto_tipo` solo admite
 * `operador`: ya no existe el «proveedor» como cuenta visible (decisión del dueño, 2026-12-21) y esta familia de
 * rutas nunca gestiona el sujeto histórico `proveedor` — eso sigue siendo de la ruta vieja `/api/proveedores/documentos*`.
 */
final class VerificacionDeSujetoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sujeto_tipo' => ['nullable', 'string', 'required_with:sujeto_id', Rule::in(['operador'])],
            'sujeto_id' => ['nullable', 'integer', 'min:1', 'required_with:sujeto_tipo'],
        ];
    }
}
