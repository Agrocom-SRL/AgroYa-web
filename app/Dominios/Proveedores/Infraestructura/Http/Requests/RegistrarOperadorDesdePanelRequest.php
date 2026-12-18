<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo de `POST /panel/cuentas/operadores`: la oficina suma un operador a un proveedor
 * tercero que ya existe. Las reglas del operador son las del registro por la API
 * ({@see RegistrarOperadorRequest::reglasDeRegistro()}), más la casilla de mayoría de edad.
 */
final class RegistrarOperadorDesdePanelRequest extends FormRequest
{
    public const PERMISO = 'proveedores.operador.crear';

    public function authorize(): bool
    {
        return app(AutorizacionPanelWeb::class)->tienePermiso($this, self::PERMISO);
    }

    protected function prepareForValidation(): void
    {
        ReglasDeContacto::normalizarCorreo($this);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'proveedor_id' => ['required', 'integer', Rule::exists('prv_proveedores', 'id')->where('tipo', TipoProveedor::Tercero->value)->whereNull('deleted_at')],
            ...RegistrarOperadorRequest::reglasDeRegistro(),
            // La oficina no guarda fecha de nacimiento: declara la mayoría de edad con una casilla.
            'mayor_de_edad' => ['required', 'accepted'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('proveedores.campos');
    }
}
