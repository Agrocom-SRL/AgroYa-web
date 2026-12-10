<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use Illuminate\Contracts\Validation\Validator as ValidadorContrato;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * `POST /panel/configuracion/{grupo}` (tarea 78, HU-55). `valores`
 * llega como array `clave => ...` (el HTML usa `name="valores[clave]"`,
 * nunca `name="{{ $clave }}"` a secas: un nombre de campo con puntos
 * literales, `mapas.google_maps_api_key`, PHP lo reescribe con guiones bajos
 * antes de que llegue a `$_POST` — el array evita ese problema).
 *
 * Las claves del catálogo traen puntos, así que las reglas por clave no pueden
 * ir en `rules()` (Laravel leería los puntos como niveles): se validan aparte,
 * con los nombres planos: las de `correo` en {@see after()} (el grupo se
 * valida entero) y las de las demás claves en {@see erroresPorClave()}, que no
 * frena el guardado de las otras claves del formulario (cada clave se guarda
 * de forma independiente).
 */
final class ActualizarConfiguracionRequest extends FormRequest
{
    /**
     * Con Gmail u Outlook el servidor, el puerto y el cifrado salen del preset (la persona no los ve), el
     * remitente por defecto es la cuenta y el nombre, «AgroYa».
     */
    protected function prepareForValidation(): void
    {
        if ($this->route('grupo') === 'integraciones' && is_array($this->input('valores'))) {
            $this->normalizarNumeroDeWhatsapp();

            return;
        }

        if ($this->route('grupo') !== 'correo' || ! is_array($this->input('valores'))) {
            return;
        }

        $valores = $this->input('valores');
        $preset = config('configuracion.proveedores_correo')[$valores['correo.proveedor'] ?? ''] ?? null;

        if (is_array($preset) && trim((string) $preset['host']) !== '') {
            $valores['correo.host'] = $preset['host'];
            $valores['correo.puerto'] = $preset['puerto'];
            $valores['correo.cifrado'] = $preset['cifrado'];
        }

        $usuario = trim((string) ($valores['correo.usuario'] ?? ''));

        if (trim((string) ($valores['correo.remitente'] ?? '')) === '' && $usuario !== '' && array_key_exists('correo.proveedor', $valores)) {
            $valores['correo.remitente'] = $usuario;
        }

        if (array_key_exists('correo.remitente_nombre', $valores) && trim((string) $valores['correo.remitente_nombre']) === '') {
            $valores['correo.remitente_nombre'] = 'AgroYa';
        }

        $this->merge(['valores' => $valores]);
    }

    /**
     * El número se acepta como la persona lo escriba o lo pegue y se guarda en E.164 ({@see NumeroDeTelefono}, la
     * única fuente del formato): sin los caracteres invisibles que trae al copiarlo de Meta (marcas de dirección
     * `\p{Cf}` y espacios sin separación), espacios, guiones, puntos ni paréntesis; `00` inicial como `+`; 8 dígitos
     * sin código de país son de Bolivia (`+591`) y `591…` sin `+` también. Si no queda un número válido, se deja
     * limpio para que {@see erroresPorClave()} lo informe.
     */
    private function normalizarNumeroDeWhatsapp(): void
    {
        $valores = (array) $this->input('valores');
        $numero = $valores['integraciones.whatsapp_numero'] ?? null;

        if (! is_string($numero)) {
            return;
        }

        $limpio = preg_replace('/[\p{Cf}\p{Z}\s\-().]/u', '', $numero) ?? $numero;
        $valores['integraciones.whatsapp_numero'] = $limpio === '' ? '' : (NumeroDeTelefono::normalizar($limpio) ?? $limpio);
        $this->merge(['valores' => $valores]);
    }

    /**
     * Errores de las claves que se validan una por una (hoy, el número de WhatsApp). Una clave inválida no se guarda,
     * pero tampoco impide que se guarden las demás del mismo formulario.
     *
     * @return array<string, string> clave del catálogo => mensaje
     */
    public function erroresPorClave(): array
    {
        if ($this->route('grupo') !== 'integraciones') {
            return [];
        }

        $valores = (array) $this->input('valores', []);
        $numero = trim((string) ($valores['integraciones.whatsapp_numero'] ?? ''));

        return $numero !== '' && ! preg_match('/^\+\d{8,15}$/', $numero)
            ? ['integraciones.whatsapp_numero' => __('configuracion.integraciones.numero_invalido')]
            : [];
    }

    /** Si la validación falla, vuelve a la pestaña del grupo que se envió (y no a la primera). */
    protected function getRedirectUrl(): string
    {
        $grupo = $this->route('grupo');

        return in_array($grupo, (array) config('configuracion.grupos'), true)
            ? route('panel.configuracion.index', ['grupo' => $grupo])
            : parent::getRedirectUrl();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'valores' => ['present', 'array'],
            'valores.*' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return list<callable(ValidadorContrato): void> */
    public function after(): array
    {
        return [function (ValidadorContrato $validador): void {
            if ($this->route('grupo') !== 'correo' || $validador->errors()->isNotEmpty()) {
                return;
            }

            /** @var array<string, ?string> $valores */
            $valores = (array) $this->input('valores', []);
            $claves = ['proveedor', 'host', 'puerto', 'cifrado', 'usuario', 'remitente', 'remitente_nombre'];
            $plano = [];

            foreach ($claves as $clave) {
                if (array_key_exists("correo.{$clave}", $valores)) {
                    $plano[$clave] = $valores["correo.{$clave}"];
                }
            }

            $propio = Validator::make($plano, [
                'proveedor' => ['sometimes', 'required', Rule::in((array) config('configuracion.claves')['correo.proveedor']['opciones'])],
                'host' => ['sometimes', 'required', 'string', 'max:253', 'regex:/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$/'],
                'puerto' => ['sometimes', 'required', 'integer', 'between:1,65535'],
                'cifrado' => ['sometimes', 'required', Rule::in((array) config('configuracion.claves')['correo.cifrado']['opciones'])],
                'usuario' => ['sometimes', 'nullable', 'string', 'max:255'],
                'remitente' => ['sometimes', 'required', 'email', 'max:255'],
                'remitente_nombre' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[^\r\n<>]*$/'],
            ], [], (array) trans('configuracion.campos_correo'));

            $propio->fails();

            foreach ($propio->errors()->messages() as $campo => $mensajes) {
                foreach ($mensajes as $mensaje) {
                    $validador->errors()->add("valores.correo.{$campo}", $mensaje);
                }
            }
        }];
    }
}
