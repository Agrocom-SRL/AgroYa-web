<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /panel/organizacion/sitio` (Organización › «Sitio público»). Todo opcional:
 * lo vacío se guarda como `null` y el sitio público oculta esa línea.
 */
final class ActualizarDatosSitioRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $url = ['nullable', 'string', 'max:255', 'url:http,https'];

        return [
            'whatsapp_soporte' => ['nullable', 'string', 'max:50'],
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
            '*.url' => __('seguridad.organizacion.sitio_error_url'),
            '*.max' => __('seguridad.organizacion.sitio_error_largo'),
        ];
    }
}
