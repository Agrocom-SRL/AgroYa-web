<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `POST /panel/proveedores`: la oficina registra a mano a un
 * proveedor independiente o tercero. Las reglas son las del registro público
 * ({@see RegistrarProveedorRequest::reglasDeRegistro()}) sin usuario ni contraseña, más la casilla de mayoría de
 * edad. La cuenta nace solo con el celular, obligatorio: el titular entra a su app con el código de un solo uso
 * (`POST /api/sesion/por-celular`, ADR 0086, enmienda del 2026-12-16). Un `username` o `password` que aún llegue
 * no se valida y se ignora.
 */
final class RegistrarProveedorDesdePanelRequest extends FormRequest
{
    public const PERMISO = 'proveedores.proveedor.crear';

    public function authorize(): bool
    {
        return app(AutorizacionPanelWeb::class)->tienePermiso($this, self::PERMISO);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reglas = RegistrarProveedorRequest::reglasDeRegistro();
        unset($reglas['username'], $reglas['password']);

        return [
            ...$reglas,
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
