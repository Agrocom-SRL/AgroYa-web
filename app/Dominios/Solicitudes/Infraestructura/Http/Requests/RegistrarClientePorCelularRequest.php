<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /api/clientes/registro-por-celular` (ADR 0082): sin usuario, contraseña ni correo. */
final class RegistrarClientePorCelularRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token_de_verificacion' => ['required', 'string', 'max:100'],
            'nombre' => ['required', 'string', 'max:80'],
            'apellido' => ['required', 'string', 'max:80'],
            'mayor_de_edad' => ['required', 'accepted'],
            'acepta_terminos_version' => ['required', 'string', 'max:20'],
            'acepta_privacidad_version' => ['required', 'string', 'max:20'],
            'uuid_dispositivo' => ['required', 'uuid'],
            'nombre_dispositivo' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'mayor_de_edad.required' => __('seguridad.legal.mayoria_requerida'),
            'mayor_de_edad.accepted' => __('seguridad.legal.mayoria_requerida'),
        ];
    }
}
