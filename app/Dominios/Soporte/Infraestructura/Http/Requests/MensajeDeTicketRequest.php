<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Requests;

use App\Dominios\Soporte\Aplicacion\ParametrosDeSoporte;
use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo de `POST /api/soporte/tickets/{id}/mensajes` y del formulario de respuesta del panel: el texto y, si hay, las capturas. */
final class MensajeDeTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'texto' => ['required', 'string', 'min:1', 'max:'.app(ParametrosDeSoporte::class)->textoMax()],
            ...CapturasDeTicket::reglas(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('soporte.campos');
    }
}
