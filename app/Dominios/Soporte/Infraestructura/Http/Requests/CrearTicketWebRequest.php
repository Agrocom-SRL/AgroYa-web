<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\CuentasPorContacto;
use App\Dominios\Soporte\Dominio\TipoDeMensajeWeb;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** `POST /soporte`: el formulario público (ADR 0112). Sin sesión y sin adjuntos. */
final class CrearTicketWebRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Los saltos de línea del navegador (CRLF) cuentan como uno, y el nombre va en una sola línea. */
    protected function prepareForValidation(): void
    {
        $limpios = [];

        if (is_string($mensaje = $this->input('mensaje'))) {
            $limpios['mensaje'] = str_replace(["\r\n", "\r"], "\n", $mensaje);
        }

        if (is_string($nombre = $this->input('nombre'))) {
            $limpios['nombre'] = trim(preg_replace('/[\r\n\x{0085}\x{2028}\x{2029}]+/u', ' ', $nombre) ?? $nombre);
        }

        $this->merge($limpios);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'correo' => ['nullable', 'required_without:celular', 'string', 'email:rfc', 'max:190'],
            'celular' => ['nullable', 'required_without:correo', 'string', 'max:30'],
            'tipo' => ['required', Rule::enum(TipoDeMensajeWeb::class)],
            'mensaje' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'correo.required_without' => __('soporte.web.errores.sin_contacto'),
            'celular.required_without' => __('soporte.web.errores.sin_contacto'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('soporte.web.campos');
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validador): void {
            $celular = $this->input('celular');

            if (is_string($celular) && $celular !== '' && $this->celularNormalizado() === null) {
                $validador->errors()->add('celular', __('soporte.web.errores.celular'));
            }
        }];
    }

    public function celularNormalizado(): ?string
    {
        $celular = $this->input('celular');

        return is_string($celular) && $celular !== '' ? app(CuentasPorContacto::class)->normalizarCelular($celular) : null;
    }

    protected function getRedirectUrl(): string
    {
        return route('sitio.soporte').'#escribir';
    }
}
