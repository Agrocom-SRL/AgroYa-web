<?php

namespace App\Dominios\Legal\Infraestructura\Http\Requests;

use App\Dominios\Legal\Infraestructura\Http\FormularioLegal;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /panel/organizacion/legal/{documento}/borrador`: el editor por secciones del panel. Llegan el título, el
 * título de la pestaña, la introducción y una lista de secciones con sus campos de texto; `FormularioLegal` los
 * convierte en el contenido del documento (`titulo`, `titulo_pestana?`, `introduccion`, `secciones`) sin perder
 * los condicionales, que viajan como JSON en un campo oculto. El orden de las secciones es el del formulario.
 */
final class GuardarBorradorLegalRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:255'],
            'titulo_pestana' => ['nullable', 'string', 'max:255'],
            'introduccion' => ['nullable', 'string', 'max:20000'],
            'secciones' => ['nullable', 'array', 'max:100'],
            'secciones.*' => ['array'],
            'secciones.*.titulo' => ['required', 'string', 'max:255'],
            'secciones.*.parrafos' => ['nullable', 'string', 'max:20000'],
            'secciones.*.items' => ['nullable', 'string', 'max:20000'],
            'secciones.*.parrafos_finales' => ['nullable', 'string', 'max:20000'],
            'secciones.*.preguntas' => ['nullable', 'string', 'max:20000'],
            'secciones.*.condicionales' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'titulo' => __('legal.panel.editor.titulo'),
            'titulo_pestana' => __('legal.panel.editor.titulo_pestana'),
            'introduccion' => __('legal.panel.editor.introduccion'),
            'secciones.*.titulo' => __('legal.panel.editor.seccion_titulo'),
        ];
    }

    /** @return array<string, mixed> */
    public function contenido(): array
    {
        return FormularioLegal::aContenido($this->validated());
    }

    protected function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator): void {
            foreach (FormularioLegal::errores($this->all()) as $campo => $clave) {
                $validator->errors()->add($campo, __($clave));
            }
        });
    }
}
