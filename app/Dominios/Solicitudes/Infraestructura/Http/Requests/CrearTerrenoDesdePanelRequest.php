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
            'latitud' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitud'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitud'],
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

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('solicitudes.campos');
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null): mixed
    {
        $datos = parent::validated($key, $default);

        if (is_array($datos)) {
            $latitud = $datos['latitud'] ?? null;
            $longitud = $datos['longitud'] ?? null;

            // Convertir latitud y longitud a geometría Point GeoJSON si ambas están presentes
            if ($latitud !== null && $longitud !== null) {
                $datos['geometria'] = [
                    'type' => 'Point',
                    'coordinates' => [(float) $longitud, (float) $latitud],
                ];
            }

            // Limpiar los campos separados
            unset($datos['latitud'], $datos['longitud']);
        }

        return $datos;
    }
}
