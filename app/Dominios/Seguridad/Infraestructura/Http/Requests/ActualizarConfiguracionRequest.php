<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ValidadorContrato;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;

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
     * El nombre visible vacío queda en «AgroYa». Servidor, puerto y cifrado no llegan ni se guardan: la conexión
     * es fija (`ConfiguracionDeCorreo`).
     */
    protected function prepareForValidation(): void
    {
        if ($this->route('grupo') !== 'correo' || ! is_array($this->input('valores'))) {
            return;
        }

        $valores = $this->input('valores');

        if (array_key_exists('correo.remitente_nombre', $valores) && trim((string) $valores['correo.remitente_nombre']) === '') {
            $valores['correo.remitente_nombre'] = 'AgroYa';
        }

        $this->merge(['valores' => $valores]);
    }

    /**
     * Errores de las claves que se validan una por una: una clave inválida no se guarda, pero tampoco impide que se
     * guarden las demás del mismo formulario. Las del grupo `apps` (ADR 0099): versiones `x.y.z` y enlaces de tienda.
     *
     * @return array<string, string> clave del catálogo => mensaje
     */
    public function erroresPorClave(): array
    {
        if ($this->route('grupo') === 'oleadas') {
            $errores = [];

            foreach ((array) $this->input('valores', []) as $clave => $valor) {
                $valor = trim((string) $valor);

                if ($valor !== '' && ! preg_match('/^[1-9]\d{0,3}$/', $valor)) {
                    $errores[(string) $clave] = __('configuracion.errores.entero_positivo');
                }
            }

            return $errores;
        }

        if ($this->route('grupo') !== 'apps') {
            return [];
        }

        $errores = [];

        foreach ((array) $this->input('valores', []) as $clave => $valor) {
            $valor = trim((string) $valor);

            if ($valor === '') {
                continue;
            }

            if (str_ends_with((string) $clave, '_url_tienda')) {
                if (! preg_match('#^https?://\S+$#', $valor)) {
                    $errores[(string) $clave] = __('configuracion.errores.enlace');
                }
            } elseif (! preg_match('/^\d+\.\d+\.\d+$/', $valor)) {
                $errores[(string) $clave] = __('configuracion.errores.version');
            }
        }

        return $errores;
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
            $claves = ['remitente', 'remitente_nombre'];
            $plano = [];

            foreach ($claves as $clave) {
                if (array_key_exists("correo.{$clave}", $valores)) {
                    $plano[$clave] = $valores["correo.{$clave}"];
                }
            }

            $propio = Validator::make($plano, [
                'remitente' => ['sometimes', 'required', 'email', 'max:255'],
                'remitente_nombre' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[^\r\n<>]*$/'],
            ], [], (array) trans('configuracion.campos_correo'));

            $propio->fails();

            foreach (preg_split('/[\s,;]+/', (string) ($valores['correo.avisos_destinatarios'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $direccion) {
                if (filter_var($direccion, FILTER_VALIDATE_EMAIL) === false) {
                    $validador->errors()->add('valores.correo.avisos_destinatarios', __('configuracion.correo.destinatarios_invalidos'));

                    break;
                }
            }

            if (! in_array($valores['correo.avisos_activos'] ?? null, [null, '0', '1'], true)) {
                $validador->errors()->add('valores.correo.avisos_activos', __('validation.in', ['attribute' => 'avisos']));
            }

            foreach ($propio->errors()->messages() as $campo => $mensajes) {
                foreach ($mensajes as $mensaje) {
                    $validador->errors()->add("valores.correo.{$campo}", $mensaje);
                }
            }
        }];
    }
}
