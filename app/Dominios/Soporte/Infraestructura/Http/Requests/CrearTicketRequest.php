<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Requests;

use App\Dominios\Soporte\Aplicacion\ParametrosDeSoporte;
use App\Dominios\Soporte\Dominio\CategoriaTicket;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo de `POST /api/soporte/tickets`: JSON sin capturas o multipart con `capturas[]` (imágenes). Que la `app` sea
 * la de la cuenta y que el servicio sea suyo lo decide el caso de uso.
 */
final class CrearTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $parametros = app(ParametrosDeSoporte::class);

        return [
            'categoria' => [
                'bail', 'required', 'string',
                static function (string $atributo, mixed $valor, Closure $fallar): void {
                    if ($valor === CategoriaTicket::Reclamo->value) {
                        $fallar(__('soporte.errores.categoria_reclamo'));
                    }
                },
                Rule::enum(CategoriaTicket::class)->only(CategoriaTicket::vigentes()),
            ],
            'asunto' => ['required', 'string', 'min:3', 'max:'.$parametros->asuntoMax()],
            'detalle' => ['required', 'string', 'min:'.$parametros->textoMin(), 'max:'.$parametros->textoMax()],
            'app' => ['nullable', 'string', Rule::in(['cliente', 'operador'])],
            'version_app' => ['nullable', 'string', 'max:30'],
            'solicitud_id' => ['nullable', 'integer', 'min:1'],
            ...CapturasDeTicket::reglas(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('soporte.campos');
    }
}
