<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Un archivo que la oficina sube en nombre de un cliente o un operador (`POST /panel/verificacion/documentos/subir`).
 * Mismas reglas de formato y peso que la app; una petición por archivo (la carga múltiple las lanza una a una).
 *
 * Decisión del dueño (2026-12-22): toda cuenta de campo es operador — el panel ya no ofrece ni acepta
 * `sujeto_tipo=proveedor` para subir un documento nuevo (ver ADR 0101, punto 1). Un documento ya guardado con ese
 * sujeto sigue viéndose en la cola y en el filtro (`TipoSujeto::Proveedor` no se retira todavía, fase 2).
 */
final class SubirDocumentoDePanelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sujeto_tipo' => ['required', Rule::in(['cliente', 'operador'])],
            'sujeto_id' => ['required', 'integer', 'min:1'],
            'tipo' => ['required', Rule::in(TipoDocumento::valores())],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:10'],
            'archivo' => ['required', ...FormatosDeDocumento::reglas($this->input('tipo') === TipoDocumento::Selfie->value)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('proveedores.campos');
    }
}
