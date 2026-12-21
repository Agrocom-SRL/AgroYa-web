<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /api/proveedores/registro-por-celular` (ADR 0082 y 0087): sin usuario ni contraseña; el correo verificado sale del token y el celular, obligatorio, queda sin verificar (ADR 0089); la cédula de identidad es obligatoria (ADR 0093). */
final class RegistrarProveedorPorCelularRequest extends FormRequest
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
            // Decisión del dueño (2026-12-21, ADR 0101): el registro público ya no crea proveedores
            // `tercero` — toda cuenta nueva es independiente (su propio operador). `tipo` ya no elige nada;
            // se acepta sin error (incluido `tercero`, de una app vieja) para no romperlas, y se ignora.
            'tipo' => ['nullable', 'string', 'max:20'],
            'mayor_de_edad' => ['required', 'accepted'],
            'acepta_terminos_version' => ['required', 'string', 'max:20'],
            'acepta_privacidad_version' => ['required', 'string', 'max:20'],
            'uuid_dispositivo' => ['required', 'uuid'],
            'nombre_dispositivo' => ['nullable', 'string', 'max:120'],
        ];
    }

    protected function prepareForValidation(): void
    {
        ReglasDeContacto::documentoConTipoPorDefecto($this, 'documento_identidad');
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
