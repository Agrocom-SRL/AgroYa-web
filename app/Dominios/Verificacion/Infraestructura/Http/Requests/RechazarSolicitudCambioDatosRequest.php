<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Rechazar una solicitud de cambio de datos desde el panel exige el motivo, que la persona ve en la app (ADR 0088). */
final class RechazarSolicitudCambioDatosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['motivo' => ['required', 'string', 'min:5', 'max:500']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['motivo' => __('seguridad.solicitudes_datos.motivo_etiqueta')];
    }
}
