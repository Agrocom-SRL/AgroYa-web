<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo de `POST /panel/cuentas/propiedades`: la oficina registra a mano
 * una propiedad de un cliente que ya existe. Las reglas son las de la API
 * ({@see CrearTerrenoRequest}), más el `cliente_id` elegido.
 */
final class CrearTerrenoDesdePanelRequest extends FormRequest
{
    public const PERMISO = 'solicitudes.propiedad.crear';

    public function authorize(): bool
    {
        return app(AutorizacionPanelWeb::class)->tienePermiso($this, self::PERMISO);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cliente_id' => ['required', 'integer', Rule::exists('sol_clientes', 'id')->whereNull('deleted_at')],
            'nombre' => ['required', 'string', 'max:120'],
            'hectareas' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,4'],
            'cultivo' => ['nullable', 'string', 'max:80'],
            'geometria' => ['nullable', 'array'],
            'geometria.type' => ['required_with:geometria', Rule::in(['Point', 'Polygon', 'MultiPolygon'])],
            'geometria.coordinates' => ['required_with:geometria', 'array', 'min:1'],
            ...$this->reglasDelPunto(),
            'limpieza' => ['nullable', Rule::enum(LimpiezaTerreno::class)],
            'referencias_acceso' => ['nullable', 'string', 'max:1000'],
            'colindantes_sensibles' => ['nullable', 'string', 'max:1000'],
            'acceso_dificil' => ['nullable', 'boolean'],
            'departamento_codigo' => ['nullable', 'string', 'required_with:provincia_codigo', Rule::exists('sol_departamentos', 'codigo')->whereNull('deleted_at')],
            'provincia_codigo' => [
                'nullable',
                'string',
                Rule::exists('sol_provincias', 'codigo')
                    ->where('departamento_codigo', (string) $this->input('departamento_codigo'))
                    ->whereNull('deleted_at'),
            ],
            'municipio' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * Un `Point` GeoJSON es `[longitud, latitud]`, dos números dentro de su rango.
     *
     * @return array<string, mixed>
     */
    private function reglasDelPunto(): array
    {
        if ($this->input('geometria.type') !== 'Point') {
            return [];
        }

        return [
            'geometria.coordinates' => ['required', 'array', 'list', 'size:2'],
            'geometria.coordinates.0' => ['required', 'numeric', 'between:-180,180'],
            'geometria.coordinates.1' => ['required', 'numeric', 'between:-90,90'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('solicitudes.campos');
    }
}
