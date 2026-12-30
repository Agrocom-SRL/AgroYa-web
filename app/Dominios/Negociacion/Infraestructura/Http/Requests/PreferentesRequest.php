<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Requests;

use App\Dominios\Negociacion\Aplicacion\ConfigurarPreferentes;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Formulario de `/panel/configuracion/preferentes`, al guardar y al ver el efecto (ADR 0120). El permiso lo mira el controlador. */
final class PreferentesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Las hectáreas viajan como decimal en texto, con coma o punto; nunca pasan por float.
        $this->merge(['hectareas_minimas' => str_replace(',', '.', trim((string) $this->input('hectareas_minimas')))]);
    }

    /** @return array<string, mixed> */
    public function rules(ConfigurarPreferentes $preferentes): array
    {
        $guardados = $preferentes->actual();
        $provincias = array_merge($guardados['provincias'], ...array_map(
            static fn (array $departamento): array => array_column($departamento['provincias'], 'codigo'),
            $preferentes->departamentos(),
        ));

        return [
            'minutos' => ['required', 'integer', 'between:5,120'],
            'criterios_exigidos' => ['required', 'integer', 'between:1,4'],
            'hectareas_minimas' => ['nullable', 'regex:/^(?=.*[1-9])\d{1,7}(\.\d{1,2})?$/'],
            'limpiezas' => ['array'],
            'limpiezas.*' => [Rule::in($preferentes->limpiezas())],
            'cultivos' => ['array'],
            // Un cultivo o provincia ya guardado que después se desactivó se puede conservar.
            'cultivos.*' => [Rule::in([...$preferentes->cultivosActivos(), ...$guardados['cultivos']])],
            'provincias' => ['array'],
            'provincias.*' => [Rule::in($provincias)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'minutos.*' => __('negociacion.preferentes.errores.minutos'),
            'criterios_exigidos.*' => __('negociacion.preferentes.errores.criterios'),
            'hectareas_minimas.regex' => __('negociacion.preferentes.errores.hectareas'),
            'limpiezas.*.in' => __('negociacion.preferentes.errores.opcion'),
            'cultivos.*.in' => __('negociacion.preferentes.errores.opcion'),
            'provincias.*.in' => __('negociacion.preferentes.errores.opcion'),
        ];
    }

    /** No se enciende con menos condiciones configuradas que las exigidas. Ver el efecto no lo exige. */
    public function withValidator(Validator $validador): void
    {
        $validador->after(function (Validator $validador): void {
            if (! $this->routeIs('panel.preferentes.actualizar') || ! $this->boolean('encendida') || $validador->errors()->isNotEmpty()) {
                return;
            }

            $datos = $this->datos();
            $configuradas = count(array_filter([$datos['hectareas_minimas'], $datos['limpiezas'], $datos['cultivos'], $datos['provincias']]));

            if ($configuradas < (int) $datos['criterios_exigidos']) {
                $validador->errors()->add('encendida', __('negociacion.preferentes.errores.faltan_condiciones', [
                    'configuradas' => $configuradas,
                    'exigidas' => $datos['criterios_exigidos'],
                ]));
            }
        });
    }

    /** @return array{encendida: bool, minutos: string, criterios_exigidos: string, hectareas_minimas: string, limpiezas: list<string>, cultivos: list<string>, provincias: list<string>} */
    public function datos(): array
    {
        $lista = fn (string $campo): array => array_values(array_unique(array_map('strval', (array) $this->input($campo, []))));

        return [
            'encendida' => $this->boolean('encendida'),
            'minutos' => (string) (int) $this->input('minutos'),
            'criterios_exigidos' => (string) (int) $this->input('criterios_exigidos'),
            'hectareas_minimas' => (string) $this->input('hectareas_minimas'),
            'limpiezas' => $lista('limpiezas'),
            'cultivos' => $lista('cultivos'),
            'provincias' => $lista('provincias'),
        ];
    }
}
