<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cuerpo de `POST /api/proveedores/operadores`: el titular de un tercero registra a un operador. */
final class RegistrarOperadorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        ReglasDeContacto::normalizarCorreo($this);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // La mayoría de edad se declara con una casilla; no se pide ni se guarda la fecha de nacimiento.
        return [...self::reglasDeRegistro(), 'mayor_de_edad' => ['required', 'accepted']];
    }

    /**
     * Las reglas del registro, que el alta manual del panel reutiliza tal cual. Sin usuario ni contraseña (ADR 0086,
     * enmienda del 2026-12-16, y ADR 0089): el operador entra a su app con el código que le llega al correo, así que el
     * correo es obligatorio (sin verificar al darlo de alta). El celular también es obligatorio, como contacto. Un `username` o `password` que aún llegue no se valida y se ignora.
     *
     * @return array<string, mixed>
     */
    public static function reglasDeRegistro(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150'],
            'email' => ReglasDeContacto::correoObligatorio(TipoCuenta::Proveedor),
            // El teléfono se normaliza a E.164 y es único entre las cuentas de proveedor (ADR 0046): repetido, `409`.
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
            // El documento del operador (ADR 0046): opcional; si llega, cuenta para la unicidad por persona.
            'documento_tipo' => ['nullable', 'string', Rule::in(ReglasDeContacto::tiposDeDocumento())],
            'documento_numero' => ['nullable', 'required_with:nombres,apellidos', 'string', 'max:40'],
            'nombres' => ['nullable', 'required_with:documento_numero', 'string', 'max:80'],
            'apellidos' => ['nullable', 'required_with:documento_numero', 'string', 'max:80'],
            'licencia_numero' => ['required', 'string', 'max:40'],
            'licencia_vence' => ['required', 'date', 'after:today'],
            'categoria_habilitacion' => ['required', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('proveedores.campos');
    }
}
