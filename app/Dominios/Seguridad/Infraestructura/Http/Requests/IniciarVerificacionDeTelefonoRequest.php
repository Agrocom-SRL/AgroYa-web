<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /api/registro/telefono`: el teléfono que se quiere verificar (E.164 o celular de Bolivia). */
final class IniciarVerificacionDeTelefonoRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['telefono' => 'teléfono'];
    }
}
