<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo (multipart) de `POST /api/verificacion/documentos` (ADR 0100, puntos B.6, B.7 y D.13): sube la selfie o
 * un lado de la cédula de identidad de cualquier sujeto (cliente, proveedor u operador). `sujeto_tipo`/`sujeto_id`
 * son opcionales (si faltan, es el sujeto propio) y, con una cuenta de cliente, el servidor los ignora siempre.
 * `sujeto_tipo` solo admite `operador`: ya no existe el «proveedor» como cuenta visible (decisión del dueño,
 * 2026-12-21). `capturada_en` es obligatoria para la selfie, sin importar el tipo de cuenta (ADR 0100, punto 13:
 * cierra la brecha de frescura que hoy tiene el proveedor y el operador en la ruta vieja). `vence_en` no se admite
 * para ningún tipo de este catálogo: la cédula de identidad no vence para ninguna cuenta (ADR 0100, punto 15).
 */
final class CargarVerificacionDeSujetoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sujeto_tipo' => ['nullable', 'string', 'required_with:sujeto_id', Rule::in(['operador'])],
            'sujeto_id' => ['nullable', 'integer', 'min:1', 'required_with:sujeto_tipo'],
            'tipo' => ['required', 'string', Rule::in([TipoDocumento::Selfie->value, TipoDocumento::CedulaAnverso->value, TipoDocumento::CedulaReverso->value])],
            'archivo' => ['required', ...FormatosDeDocumento::reglas($this->input('tipo') === TipoDocumento::Selfie->value)],
            'capturada_en' => $this->input('tipo') === TipoDocumento::Selfie->value ? ['required', 'date'] : ['prohibited'],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:10'],
            // La cédula de identidad no vence para ninguna cuenta (ADR 0100, punto 15): a diferencia de la ruta
            // vieja del proveedor (que lo acepta y lo ignora, por compatibilidad), acá se rechaza si llega.
            'vence_en' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('proveedores.campos');
    }
}
