<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Requests;

use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo de `POST /panel/cuentas/proveedores`: la oficina registra a mano a un operador, con los mismos datos que
 * pide la app (ADR 0101, cierre): nombres, apellidos, celular, correo, documento de identidad y una empresa
 * opcional de referencia. Sin «Nombre completo», razón social, NIT ni usuario/contraseña — el nombre completo y la
 * razón social (igual al nombre completo, para un independiente) los arma
 * {@see RegistrarProveedor::ejecutar()}, no esta clase ni el controlador.
 * El correo es obligatorio: el titular entra a su app con el código que le llega
 * ahí (ADR 0089, enmienda del 2026-12-17); el celular también, como contacto.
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

    /**
     * Las reglas vigentes del alta manual (ADR 0101, cierre): nada de `nombre`, `username`, `password`,
     * `razon_social` ni `documento_fiscal` — eso no se pide ni se valida, no se «quita» de un listado heredado.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Decisión del dueño (2026-12-21, ADR 0101): toda alta del panel es un operador (independiente), nunca
            // una empresa con varios operadores. `registrables()` sigue admitiendo `tercero` para el registro
            // público histórico y los comandos de demo; el panel restringe aparte, acá.
            'tipo' => ['required', Rule::in([TipoProveedor::Independiente->value])],
            // E.164 con Bolivia por defecto (ADR 0046): único entre las cuentas de proveedor.
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
            'email' => ReglasDeContacto::correoObligatorio(TipoCuenta::Proveedor),
            // Datos de la persona (el operador): el administrador los revisa al aprobar.
            'nombres' => ['required', 'string', 'max:80'],
            'apellidos' => ['required', 'string', 'max:80'],
            // Documento de la persona (ADR 0046): `documento_tipo` (por defecto `ci`) y su número.
            // `documento_identidad` es el nombre de siempre del número y se sigue aceptando.
            'documento_tipo' => ['nullable', 'string', Rule::in(ReglasDeContacto::tiposDeDocumento())],
            'documento_numero' => ['nullable', 'string', 'max:40'],
            'documento_identidad' => ['required_without:documento_numero', 'nullable', 'string', 'max:30'],
            // La oficina no guarda fecha de nacimiento: declara la mayoría de edad con una casilla.
            'mayor_de_edad' => ['required', 'accepted'],
            // Dato de referencia opcional (ADR 0096, punto 3), distinto de `razon_social`; ya existe en el
            // registro por celular de la app, y también en el alta a mano del panel.
            'empresa' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('proveedores.campos');
    }
}
