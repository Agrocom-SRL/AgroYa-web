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

/** Cuerpo de `POST /api/solicitudes` (especificación §10.1). */
final class CrearSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'uuid_cliente' => ['required', 'uuid'],
            'terreno_id' => ['required', 'integer'],
            'tipo_aplicacion' => ['required', Rule::enum(TipoAplicacionServicio::class)],
            'hectareas_solicitadas' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,4'],
            'cultivo' => ['nullable', 'string', 'max:80'],
            // Texto libre (marca, dosis). Si el cliente solo marca productos del catálogo, el servidor lo arma con sus nombres.
            'producto_indicado' => ['nullable', 'required_without:productos', 'string', 'max:500'],
            'tipo_insumo' => ['nullable', 'required_with:productos', Rule::enum(TipoInsumoSolicitud::class)],
            'productos' => ['nullable', 'array', 'list', 'min:1', 'max:'.count(CatalogoDeProductos::codigos())],
            'productos.*' => ['string', 'distinct', Rule::in($this->productosDelTipo())],
            'numero_aplicaciones' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('negociacion.aplicaciones_maximas', 3)],
            'aporta_producto' => ['nullable', Rule::enum(AportaProducto::class)],
            'ventana_desde' => ['nullable', 'required_with:ventana_hasta', 'date_format:Y-m-d'],
            'ventana_hasta' => ['nullable', 'required_with:ventana_desde', 'date_format:Y-m-d', 'after_or_equal:ventana_desde'],
            'urgente' => ['nullable', 'boolean'],
            // Las reglas de la fecha límite (obligatoria si es urgente, tope, no anterior a la fecha deseada) viven en el caso de uso.
            'fecha_limite' => ['nullable', 'date_format:Y-m-d'],
            'motivo_urgencia' => ['nullable', Rule::enum(MotivoUrgencia::class)],
            // Si no vienen, se copian del terreno.
            'limpieza' => ['nullable', Rule::enum(LimpiezaTerreno::class)],
            // Cómo están dispuestos los lotes a fumigar; el operador lo usa para cotizar.
            'disposicion_lotes' => ['nullable', Rule::enum(DisposicionLotes::class)],
            'amplia_a_otros_departamentos' => ['nullable', 'boolean'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'detalle_hectareas' => ['nullable', 'string', 'max:500'],
            'precio_ha_propuesto' => ['nullable', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,4'],
            'justificacion_precio' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Los productos válidos son los del tipo de insumo enviado; sin un tipo válido, ninguno
     * (el error de `tipo_insumo` ya explica qué falta).
     *
     * @return list<string>
     */
    private function productosDelTipo(): array
    {
        $tipo = TipoInsumoSolicitud::tryFrom((string) $this->input('tipo_insumo'));

        return $tipo === null ? [] : CatalogoDeProductos::de($tipo);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('solicitudes.campos');
    }
}
