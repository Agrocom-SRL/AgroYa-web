<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /panel/datos-empresa` (Sistema › Datos de la empresa). Todo opcional:
 * lo vacío se guarda como `null` y el sitio público oculta esa línea.
 */
final class ActualizarDatosSitioRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $url = ['nullable', 'string', 'max:255', 'url:http,https'];

        return [
            'razon_social' => ['nullable', 'string', 'max:255'],
            'nit' => ['nullable', 'string', 'max:50'],
            'correo_soporte' => ['nullable', 'string', 'max:255', 'email'],
            'telefono_soporte' => ['nullable', 'string', 'max:50'],
            'whatsapp_soporte' => ['nullable', 'string', 'max:50'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'ciudad' => ['nullable', 'string', 'max:120'],
            'url_publica' => $url,
            'play_cliente_url' => $url,
            'play_operador_url' => $url,
            'appstore_cliente_url' => $url,
            'appstore_operador_url' => $url,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'correo_soporte.email' => __('datos_empresa.error_correo'),
            '*.url' => __('datos_empresa.error_url'),
            '*.max' => __('datos_empresa.error_largo'),
        ];
    }
}
