<?php

namespace App\Dominios\Seguridad\Contratos;

use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Dominio\TipoDocumento;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Lo que los registros del marketplace piden a Seguridad sobre teléfono, correo y documento
 * (ADR 0046, puntos 7, 9 y 24): el formato (E.164, Bolivia por defecto), el correo único POR
 * TIPO de cuenta y los tipos de documento. Vive en `Contratos/` para que `Proveedores` y
 * `Solicitudes` validen y normalicen sin importar `SecUser` ni el dominio de Seguridad.
 */
final class ReglasDeContacto
{
    /** El teléfono, en E.164, o `null` si no es un teléfono reconocible ni se envió. */
    public static function telefono(?string $crudo): ?string
    {
        return $crudo === null || trim($crudo) === '' ? null : NumeroDeTelefono::normalizar($crudo);
    }

    /** Regla de validación de un teléfono: lo que `NumeroDeTelefono` no entiende se rechaza. */
    public static function reglaTelefono(): Closure
    {
        return static function (string $atributo, mixed $valor, Closure $falla): void {
            if (! is_string($valor) || NumeroDeTelefono::normalizar($valor) === null) {
                $falla(__('seguridad.validacion.telefono_invalido'));
            }
        };
    }

    /**
     * Contraseña de una cuenta de app (ADR 0046, punto 31): 4 caracteres como mínimo y ninguna otra regla de composición.
     * Lo compensan el límite de intentos y el bloqueo temporal del login.
     *
     * @return list<string>
     */
    public static function reglasDeContrasena(): array
    {
        return ['required', 'string', 'min:4', 'max:100'];
    }

    /** El correo es único entre las cuentas vivas del MISMO tipo (el mismo correo puede estar en una de cliente y una de proveedor). */
    public static function correoUnico(TipoCuenta $tipo): Unique
    {
        return Rule::unique('sec_usuarios', 'email')->where('tipo_cuenta', $tipo->value)->whereNull('deleted_at');
    }

    /**
     * El correo de un alta de cuenta de app (ADR 0089, enmienda del 2026-12-17): obligatorio, porque el código de acceso
     * llega solo por correo; con formato válido y único por tipo de cuenta. No se verifica al darlo de alta: se prueba la
     * primera vez que la persona entra. Va junto con {@see self::normalizarCorreo()}.
     *
     * @return list<mixed>
     */
    public static function correoObligatorio(TipoCuenta $tipo): array
    {
        return ['required', 'string', 'email:rfc', 'max:150', self::correoUnico($tipo)];
    }

    /** Recorta y pasa a minúsculas el `email` del cuerpo antes de validar, para que la unicidad no dependa de mayúsculas. */
    public static function normalizarCorreo(Request $request): void
    {
        $correo = $request->input('email');

        if (is_string($correo)) {
            $request->merge(['email' => mb_strtolower(trim($correo))]);
        }
    }

    /**
     * Lo que el AUTORREGISTRO desde la app suma a las reglas del alta (ADR 0046, punto 24; `tiendas-y-privacidad.md`
     * 1.8): el correo de respaldo es obligatorio (es adonde llega el código para recuperar el acceso o cambiar el
     * teléfono). Las altas de la oficina y del encargado de una empresa no usan estas reglas. Hasta el 2026-12-22
     * también pedía la declaración de mayoría de edad y la versión aceptada de los términos y la privacidad; se retiró
     * (sin ruta pública que use este método: queda para un futuro autorregistro con usuario y contraseña).
     *
     * @return array<string, list<mixed>>
     */
    public static function reglasDeAutorregistro(TipoCuenta $tipo): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:150', self::correoUnico($tipo)],
            'mayor_de_edad' => ['required', 'accepted'],
            'acepta_terminos_version' => ['required', 'string', 'max:20'],
            'acepta_privacidad_version' => ['required', 'string', 'max:20'],
            'uuid_dispositivo' => ['nullable', 'uuid'],
            // Verificación del teléfono (ADR 0071): el teléfono de la cuenta sale del token, no del cuerpo.
            'token_de_verificacion' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Mensajes propios de {@see self::reglasDeAutorregistro()}: dicen para qué sirve cada dato.
     *
     * @return array<string, string>
     */
    public static function mensajesDeAutorregistro(): array
    {
        return [
            'email.required' => __('seguridad.legal.correo_requerido'),
            'mayor_de_edad.required' => __('seguridad.legal.mayoria_requerida'),
            'mayor_de_edad.accepted' => __('seguridad.legal.mayoria_requerida'),
        ];
    }

    /**
     * Si el registro trae un `token_de_verificacion` que sirve, el teléfono de la cuenta es el del token y se ignora el del
     * cuerpo (ADR 0071). Un token que no sirve deja el cuerpo como está: el alta lo rechaza con `422`.
     */
    public static function aplicarTelefonoVerificado(Request $request): void
    {
        $token = $request->input('token_de_verificacion');
        $telefono = is_string($token) ? app(VerificacionPreviaDeTelefono::class)->telefonoDelToken($token) : null;

        if ($telefono !== null) {
            $request->merge(['telefono' => $telefono]);
        }
    }

    /**
     * Los tipos de documento que acepta un alta o una edición nueva: solo `ci` (ADR 0098), para el cliente, el proveedor y el
     * operador. `pasaporte` y `licencia_conducir` siguen en {@see TipoDocumento} para leer a las personas ya guardadas con ellos.
     *
     * @return list<string>
     */
    public static function tiposDeDocumento(): array
    {
        return TipoDocumento::aceptadosEnAltas();
    }

    /**
     * Reglas del documento de identidad `{tipo, numero}` de una cuenta de app (ADR 0093): el registro y la edición de datos
     * personales usan las mismas. `tipo` es opcional y vale `ci` si no llega ({@see self::documentoConTipoPorDefecto()});
     * `numero` acepta letras, números, espacios, puntos y guiones (4 a 20). Una cédula boliviana además tiene la forma
     * `1234567`, con complemento `-1A` y extensión `LP` opcionales (`1234567-1A LP`).
     *
     * @return array<string, list<mixed>>
     */
    public static function reglasDocumentoDeIdentidad(string $campo, bool $obligatorio): array
    {
        return [
            $campo => [$obligatorio ? 'required' : 'sometimes', 'array:tipo,numero'],
            "{$campo}.tipo" => ['nullable', 'string', Rule::in(self::tiposDeDocumento())],
            "{$campo}.numero" => ["required_with:{$campo}", 'string', 'min:4', 'max:20', 'regex:/^[\pL\pN .\-]+$/u',
                Rule::when(static fn (Fluent $datos): bool => in_array($datos->get("{$campo}.tipo"), [null, '', TipoDocumento::Ci->value], true), [self::reglaCedulaBoliviana()]),
            ],
        ];
    }

    /** Pone `tipo: ci` al documento que llega sin tipo, antes de validar. */
    public static function documentoConTipoPorDefecto(Request $request, string $campo): void
    {
        $documento = $request->input($campo);

        if (is_array($documento) && (! isset($documento['tipo']) || $documento['tipo'] === '')) {
            $request->merge([$campo => [...$documento, 'tipo' => TipoDocumento::Ci->value]]);
        }
    }

    /** El número de documento normalizado (mayúsculas, sin espacios ni puntos), como lo guarda la persona. */
    public static function numeroDeDocumento(string $crudo): string
    {
        return TipoDocumento::normalizarNumero($crudo);
    }

    private static function reglaCedulaBoliviana(): Closure
    {
        return static function (string $atributo, mixed $valor, Closure $falla): void {
            if (is_string($valor)
                && preg_match('/^\d{4,10}(-?[0-9A-Z]{1,2})?([A-Z]{2,4})?$/', TipoDocumento::normalizarNumero($valor)) !== 1) {
                $falla(__('seguridad.validacion.cedula_invalida'));
            }
        };
    }
}
