<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Aplicacion\ActualizarPreferenciaUsuario;
use App\Dominios\Seguridad\Dominio\TemaPreferencia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cuerpo de `PUT /api/preferencias/app`: tema y/o idioma; lo que no se envía conserva su valor. */
final class GuardarPreferenciasDeAppRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tema' => ['sometimes', 'string', Rule::enum(TemaPreferencia::class)],
            'idioma' => ['sometimes', 'string', Rule::in(ActualizarPreferenciaUsuario::IDIOMAS_SOPORTADOS)],
        ];
    }
}
