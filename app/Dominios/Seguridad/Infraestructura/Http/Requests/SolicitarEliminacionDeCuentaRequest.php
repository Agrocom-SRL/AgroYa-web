<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /api/cuenta/eliminacion` (ADR 0047, punto 2): se confirma con el código que llegó al correo (ADR 0089). Las cuentas
 * de app no tienen contraseña (ADR 0082).
 */
final class SolicitarEliminacionDeCuentaRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'max:10'],
        ];
    }
}
