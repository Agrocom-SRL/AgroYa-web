<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `PUT /panel/perfil` (tarea 66): autoservicio del guard `interno`. El
 * cambio de contraseña es opcional — si no viene `password`, `password_actual`
 * tampoco se exige (la guarda real de que sí matchee el hash vigente es
 * `ActualizarPerfilPropio`, no esta clase: acá solo se valida forma).
 *
 * `name` NO figura acá a propósito (9/9/2026): un `name` que llegue en el
 * POST se descarta con el resto de lo no declarado, porque el controlador
 * usa `validated()`. Es la mitad server-side de que el nombre sea de lectura
 * en la pantalla — el campo deshabilitado del formulario no defiende nada por
 * sí solo. Quién sí puede cambiarlo: Seguridad › Usuarios
 * ({@see ActualizarUsuarioRequest}), donde queda en bitácora con autor.
 */
final class ActualizarPerfilRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => [
                'nullable',
                'string',
                'email',
                'max:150',
                Rule::unique('sec_usuarios', 'email')->where('tipo_cuenta', 'panel')->whereNull('deleted_at')->ignore($this->user('interno')),
            ],
            'password_actual' => ['required_with:password', 'string'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.unique' => __('seguridad.validacion.usuario_email_unico'),
            'password_actual.required_with' => __('seguridad.validacion.perfil_password_actual_requerida'),
            'password.confirmed' => __('seguridad.validacion.perfil_password_confirmacion'),
        ];
    }
}
