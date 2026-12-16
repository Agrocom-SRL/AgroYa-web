<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /api/cuenta/eliminacion` (ADR 0047, punto 2): se confirma con el código o, para quien prueba su celular con Firebase
 * Phone Auth, con el ID token (ADR 0087, paso 4); exactamente uno. Las cuentas de app no tienen contraseña (ADR 0082).
 */
final class SolicitarEliminacionDeCuentaRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'codigo' => ['required_without:firebase_id_token', 'prohibits:firebase_id_token', 'nullable', 'string', 'max:10'],
            'firebase_id_token' => ['required_without:codigo', 'nullable', 'string', 'max:4096'],
        ];
    }
}
