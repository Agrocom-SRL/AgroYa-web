<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `POST /panel/cuentas/proveedores`: la oficina registra a mano a un
 * proveedor independiente o tercero. Las reglas son las del registro público
 * ({@see RegistrarProveedorRequest::reglasDeRegistro()}) sin usuario ni contraseña, más la casilla de mayoría de
 * edad. El correo es obligatorio: el titular entra a su app con el código que le llega ahí (ADR 0089, enmienda del
 * 2026-12-17); el celular también, como contacto. Un `username` o `password` que aún llegue
 * no se valida y se ignora.
 */
final class RegistrarProveedorDesdePanelRequest extends FormRequest
{
    public const PERMISO = 'proveedores.proveedor.crear';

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
        $reglas = RegistrarProveedorRequest::reglasDeRegistro();
        unset($reglas['username'], $reglas['password']);

        return [
            ...$reglas,
            'email' => ReglasDeContacto::correoObligatorio(TipoCuenta::Proveedor),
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
