<?php

namespace App\Dominios\Calificaciones\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Formulario del panel para resolver una penalización o una restricción: la decisión y un motivo de 10 a 1000 caracteres. */
final class ResolverSancionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:exonerada,confirmada,trasladada,rechazada,levantada'],
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('calificaciones.campos');
    }
}
