<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Solicitudes\Aplicacion\GestionarCultivos;
use App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo de `POST /panel/cultivos` y `PUT /panel/cultivos/{cultivo}`. La unicidad del nombre la
 * decide {@see GestionarCultivos}; el permiso, el controlador contra el rol activo.
 */
final class GuardarCultivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:'.GestionarCultivos::LARGO_MAXIMO],
            'categoria' => ['required', Rule::enum(CategoriaDeCultivo::class)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('solicitudes.cultivos.campos');
    }
}
