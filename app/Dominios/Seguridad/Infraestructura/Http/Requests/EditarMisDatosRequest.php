<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * `PATCH /api/cuenta/mis-datos`: actualización parcial. Los datos que no se editan por acá se rechazan con 422 y su motivo
 * (no se ignoran en silencio). El permiso de cada campo lo decide el caso de uso, no esta validación de forma.
 */
final class EditarMisDatosRequest extends FormRequest
{
    /** Campo no editable → clave del motivo en `seguridad.mis_datos`. */
    private const NO_EDITABLES = [
        'documento_identidad' => 'documento',
        'documento_tipo' => 'documento',
        'documento_numero' => 'documento',
        'fecha_nacimiento' => 'documento',
        'username' => 'username',
        'telefono' => 'telefono',
        'tipo_cuenta' => 'no_editable',
        'aprobacion' => 'no_editable',
        'estado' => 'no_editable',
        'nombre_completo' => 'no_editable',
    ];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var SecUser $cuenta */
        $cuenta = $this->user('sanctum');

        $reglas = [
            'nombres' => ['sometimes', 'string', 'min:2', 'max:80'],
            'apellidos' => ['sometimes', 'string', 'min:2', 'max:80'],
            'correo_respaldo' => ['sometimes', 'email:rfc', 'max:150', ReglasDeContacto::correoUnico($cuenta->tipo_cuenta)->ignore($cuenta->id)],
            'password' => ['required_with:correo_respaldo', 'nullable', 'string', 'max:100'],
        ];

        foreach (array_keys(self::NO_EDITABLES) as $campo) {
            $reglas[$campo] = ['prohibited'];
        }

        return $reglas;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $mensajes = [
            'password.required_with' => __('seguridad.mis_datos.correo_requiere_password'),
            'correo_respaldo.unique' => __('seguridad.validacion.usuario_email_unico'),
        ];

        foreach (self::NO_EDITABLES as $campo => $clave) {
            $mensajes["{$campo}.prohibited"] = __("seguridad.mis_datos.{$clave}");
        }

        return $mensajes;
    }

    public function withValidator(Validator $validador): void
    {
        $validador->after(function (Validator $validador): void {
            if ($validador->errors()->isEmpty() && ! $this->hasAny(['nombres', 'apellidos', 'correo_respaldo'])) {
                $validador->errors()->add('cambios', __('seguridad.mis_datos.sin_cambios'));
            }
        });
    }
}
