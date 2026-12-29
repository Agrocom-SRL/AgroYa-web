<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Solicitudes\Dominio\AportaProducto;
use App\Dominios\Solicitudes\Dominio\CatalogoDeProductos;
use App\Dominios\Solicitudes\Dominio\DisposicionLotes;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use App\Dominios\Solicitudes\Dominio\MotivoUrgencia;
use App\Dominios\Solicitudes\Dominio\TipoAplicacionServicio;
use App\Dominios\Solicitudes\Dominio\TipoInsumoSolicitud;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo de `PATCH /api/solicitudes/{id}` (ADR 0065): parcial, solo lo que llega cambia; una clave con `null` limpia un campo
 * opcional. Las reglas que dependen de lo vigente (hectáreas contra el terreno, productos contra el tipo de insumo, fecha límite)
 * viven en el caso de uso.
 */
final class EditarSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'terreno_id' => ['sometimes', 'required', 'integer'],
            'tipo_aplicacion' => ['sometimes', 'required', Rule::enum(TipoAplicacionServicio::class)],
            'hectareas_solicitadas' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,4'],
            'cultivo' => ['sometimes', 'nullable', 'string', 'max:80'],
            'producto_indicado' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tipo_insumo' => ['sometimes', 'nullable', Rule::enum(TipoInsumoSolicitud::class)],
            'productos' => ['sometimes', 'nullable', 'array', 'list', 'max:'.count(CatalogoDeProductos::codigos())],
            'productos.*' => ['string', 'distinct', Rule::in(CatalogoDeProductos::codigos())],
            'numero_aplicaciones' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.(int) config('negociacion.aplicaciones_maximas', 3)],
            'aporta_producto' => ['sometimes', 'required', Rule::enum(AportaProducto::class)],
            'ventana_desde' => ['sometimes', 'nullable', 'required_with:ventana_hasta', 'date_format:Y-m-d'],
            'ventana_hasta' => ['sometimes', 'nullable', 'required_with:ventana_desde', 'date_format:Y-m-d', 'after_or_equal:ventana_desde'],
            'urgente' => ['sometimes', 'nullable', 'boolean'],
            'fecha_limite' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'motivo_urgencia' => ['sometimes', 'nullable', Rule::enum(MotivoUrgencia::class)],
            'amplia_a_otros_departamentos' => ['sometimes', 'boolean'],
            'limpieza' => ['sometimes', 'nullable', Rule::enum(LimpiezaTerreno::class)],
            'disposicion_lotes' => ['sometimes', 'nullable', Rule::enum(DisposicionLotes::class)],
            'observaciones' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'detalle_hectareas' => ['sometimes', 'nullable', 'string', 'max:500'],
            'precio_ha_propuesto' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,4'],
            'justificacion_precio' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('solicitudes.campos');
    }
}
