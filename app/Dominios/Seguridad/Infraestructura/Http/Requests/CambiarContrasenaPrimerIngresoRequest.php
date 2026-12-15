<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /panel/cambiar-contrasena` (ADR 0083): la nueva contraseña no puede repetir la actual ni la de carga (`0000`).
 */
final class CambiarContrasenaPrimerIngresoRequest extends FormRequest
{
    /** Contraseña con la que se siembran las cuentas del panel: nunca vale como contraseña elegida. */
    public const CONTRASENA_DE_CARGA = '0000';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'password_actual' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:password_actual', 'not_in:'.self::CONTRASENA_DE_CARGA],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'password_actual.required' => __('seguridad.validacion.perfil_password_actual_requerida'),
            'password.confirmed' => __('seguridad.validacion.perfil_password_confirmacion'),
            'password.different' => __('seguridad.cambiar_contrasena.igual_a_la_actual'),
            'password.not_in' => __('seguridad.cambiar_contrasena.contrasena_de_carga'),
        ];
    }
}
