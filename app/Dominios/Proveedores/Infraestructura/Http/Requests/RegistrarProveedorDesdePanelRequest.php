<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo de `POST /panel/cuentas/proveedores`: la oficina registra a mano a un proveedor. Las reglas son las del
 * registro público ({@see RegistrarProveedorRequest::reglasDeRegistro()}) sin usuario ni contraseña, más la casilla
 * de mayoría de edad. El correo es obligatorio: el titular entra a su app con el código que le llega ahí (ADR 0089,
 * enmienda del 2026-12-17); el celular también, como contacto. Un `username` o `password` que aún llegue
 * no se valida y se ignora.
 *
 * Decisión del dueño (2026-12-21, ADR 0101, cierre): el operador es siempre la unidad — ya no nacen empresas
 * (`tercero`) con varios operadores, tampoco desde el panel. `tipo` solo acepta `independiente`: una app o un
 * formulario viejo que todavía mande `tercero` ve `422` en vez de crear una empresa nueva. `propio` (Agrocom) sigue
 * sin alta por este formulario (es una marca que pone el personal sobre un proveedor ya existente, nunca deducida
 * de `empresa`); un proveedor `tercero` que ya existía de antes de esta decisión no se toca.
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
        // Toda alta del panel es un operador independiente (ADR 0101): asignar tipo por defecto si no llega.
        if (! $this->has('tipo')) {
            $this->merge(['tipo' => TipoProveedor::Independiente->value]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reglas = RegistrarProveedorRequest::reglasDeRegistro();
        unset($reglas['username'], $reglas['password'], $reglas['razon_social'], $reglas['documento_fiscal']);

        return [
            ...$reglas,
            // Decisión del dueño (2026-12-21, ADR 0101): toda alta del panel es un operador (independiente), nunca
            // una empresa con varios operadores. `registrables()` sigue admitiendo `tercero` para el registro
            // público histórico y los comandos de demo; el panel restringe aparte, acá.
            'tipo' => ['required', Rule::in([TipoProveedor::Independiente->value])],
            'email' => ReglasDeContacto::correoObligatorio(TipoCuenta::Proveedor),
            // La oficina no guarda fecha de nacimiento: declara la mayoría de edad con una casilla.
            'mayor_de_edad' => ['required', 'accepted'],
            // Dato de referencia opcional (ADR 0096, punto 3), distinto de `razon_social`; ya existe en el
            // registro por celular de la app, pero faltaba en el alta a mano del panel.
            'empresa' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('proveedores.campos');
    }
}
