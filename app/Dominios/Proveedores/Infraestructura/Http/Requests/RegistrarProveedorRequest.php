<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cuerpo de `POST /api/proveedores/registro` (registro público, ADR 0032). */
final class RegistrarProveedorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Las reglas del alta más las del autorregistro: correo de respaldo obligatorio, mayoría de edad y versiones
     * aceptadas de los términos y la privacidad (ADR 0046, punto 31).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...self::reglasDeRegistro(), ...ReglasDeContacto::reglasDeAutorregistro(TipoCuenta::Proveedor)];
    }

    /**
     * Las reglas del alta, que el alta manual del panel reutiliza tal cual (ahí el correo sigue siendo opcional y no
     * hay declaración ni aceptación: la cuenta creada por la oficina acepta en su primer ingreso).
     *
     * @return array<string, mixed>
     */
    public static function reglasDeRegistro(): array
    {
        $tipos = array_map(static fn (TipoProveedor $tipo): string => $tipo->value, TipoProveedor::registrables());

        return [
            'tipo' => ['required', Rule::in($tipos)],
            ...ReglasDeCuenta::reglas(),
            // E.164 con Bolivia por defecto (ADR 0046): único entre las cuentas de proveedor.
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
            'razon_social' => ['required', 'string', 'max:150'],
            // Datos de la persona (el piloto o el titular): el administrador los revisa al aprobar.
            'nombres' => ['required', 'string', 'max:80'],
            'apellidos' => ['required', 'string', 'max:80'],
            // Documento de la persona (ADR 0046): `documento_tipo` (por defecto `ci`) y su número. `documento_identidad`
            // es el nombre de siempre del número y se sigue aceptando mientras las apps no envíen `documento_numero`.
            'documento_tipo' => ['nullable', 'string', Rule::in(ReglasDeContacto::tiposDeDocumento())],
            'documento_numero' => ['nullable', 'string', 'max:40'],
            'documento_identidad' => ['required_without:documento_numero', 'nullable', 'string', 'max:30'],
            'fecha_nacimiento' => ['required', 'date_format:Y-m-d', 'before:-18 years'],
            'documento_fiscal' => ['required', 'string', 'max:30'],
            // El independiente es su propio piloto: sin licencia no hay proveedor.
            'licencia_numero' => ['required_if:tipo,independiente', 'nullable', 'string', 'max:40'],
            'licencia_vence' => ['required_if:tipo,independiente', 'nullable', 'date', 'after:today'],
            'categoria_habilitacion' => ['required_if:tipo,independiente', 'nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('proveedores.campos');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ReglasDeContacto::mensajesDeAutorregistro();
    }
}
