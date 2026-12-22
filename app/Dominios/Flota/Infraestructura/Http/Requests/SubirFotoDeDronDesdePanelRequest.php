<?php

namespace App\Dominios\Flota\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Una foto del dron que el administrador sube en nombre de un proveedor (`POST /panel/cuentas/drones/{id}/fotos`).
 * Mismas reglas de formato y peso que la app; una petición por archivo (la carga múltiple las lanza una a una).
 */
final class SubirFotoDeDronDesdePanelRequest extends FormRequest
{
    public const PERMISO = 'flota.dron.crear';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'archivo' => ['required', ...FormatosDeDocumento::reglas(false)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('flota.campos');
    }
}
