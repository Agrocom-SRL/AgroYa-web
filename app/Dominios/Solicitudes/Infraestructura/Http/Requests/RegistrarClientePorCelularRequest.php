<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /api/clientes/registro-por-celular` (ADR 0082 y 0087): sin usuario ni contraseña; el correo verificado sale del token y el celular, obligatorio, queda sin verificar (ADR 0089); la cédula de identidad es obligatoria (ADR 0093). */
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
            // El correo verificado sale del token (ADR 0089); el celular es obligatorio y se guarda sin verificar.
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
            'correo' => ['nullable', 'string', 'email', 'max:255'],
            'nombre' => ['required', 'string', 'max:80'],
            'apellido' => ['required', 'string', 'max:80'],
            // Dato de referencia opcional, sin exigir una organización formal (ADR 0096, punto 3).
            'empresa' => ['nullable', 'string', 'max:150'],
            // La cédula de identidad (ADR 0093): crea o enlaza a la persona de la cuenta (ADR 0046, punto 7).
            ...ReglasDeContacto::reglasDocumentoDeIdentidad('documento_identidad', true),
            // La casilla del registro es la aceptación única (ADR 0108): se guarda la versión que la app mostró y, si no
            // la envía, la vigente. Nunca bloquea el registro. `mayor_de_edad` se recibe y no se guarda.
            'mayor_de_edad' => ['sometimes'],
            'acepta_terminos_version' => ['sometimes', 'nullable', 'string', 'max:20'],
            'acepta_privacidad_version' => ['sometimes', 'nullable', 'string', 'max:20'],
            'uuid_dispositivo' => ['required', 'uuid'],
            'nombre_dispositivo' => ['nullable', 'string', 'max:120'],
        ];
    }

    protected function prepareForValidation(): void
    {
        ReglasDeContacto::documentoConTipoPorDefecto($this, 'documento_identidad');
    }
}
