<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Dominio\CentroideDeGeometria;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Solicitudes\Aplicacion\GestionarFotosDeTerreno;
use App\Dominios\Solicitudes\Contratos\DatosSolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\LecturaMercado;
use App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\TerrenoFoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lee del mercado solo lo que un operador puede ver antes de ofertar
 * (`negociacion-contrato.md` §3.4 y §8): lotes, hectáreas, precio propuesto y
 * datos de la solicitud. Ni el nombre, ni el teléfono, ni el documento del
 * cliente salen de acá.
 */
final class LecturaMercadoEloquent implements LecturaMercado
{
    public function __construct(private readonly RestriccionesDeCuenta $restricciones) {}

    public function abiertas(array $filtros): array
    {
        // La categoría del catálogo de cada nombre, para los filtros rápidos de cultivo de la app.
        $categorias = Cultivo::query()->get(['nombre', 'categoria'])
            ->mapWithKeys(fn (Cultivo $cultivo): array => [mb_strtolower($cultivo->nombre) => $cultivo->categoria->value])
            ->all();

        return $this->sinSancionados($this->consulta())
            ->when(isset($filtros['hectareas_min']), fn (Builder $q) => $q->where('hectareas_solicitadas', '>=', $filtros['hectareas_min']))
            ->when(isset($filtros['hectareas_max']), fn (Builder $q) => $q->where('hectareas_solicitadas', '<=', $filtros['hectareas_max']))
            ->when(isset($filtros['precio_ha_min']), fn (Builder $q) => $q->where('precio_ha_propuesto', '>=', $filtros['precio_ha_min']))
            ->when(isset($filtros['precio_ha_max']), fn (Builder $q) => $q->where('precio_ha_propuesto', '<=', $filtros['precio_ha_max']))
            ->when(! empty($filtros['fecha_hasta']), fn (Builder $q) => $q->where(fn (Builder $f) => $f->whereNull('ventana_desde')->orWhereDate('ventana_desde', '<=', $filtros['fecha_hasta'])))
            ->when(! empty($filtros['cultivo']), fn (Builder $q) => $q->where('cultivo', 'like', '%'.$filtros['cultivo'].'%'))
            // «Potrero» de la app: todas las pasturas del catálogo (Pasto, Potrero y demás), sin importar mayúsculas.
            // El cultivo de la solicitud es texto libre; una categoría desconocida no trae nada.
            ->when(! empty($filtros['categoria_cultivo']), fn (Builder $q) => $this->deCategoria($q, (string) $filtros['categoria_cultivo']))
            ->when(! empty($filtros['tipo_aplicacion']), fn (Builder $q) => $q->where('tipo_aplicacion', $filtros['tipo_aplicacion']))
            // Filtro rápido «Urgente» (agroya #488): solo urgente=1 filtra; urgente=0 o ausente no restringe.
            ->when(isset($filtros['urgente']) && filter_var($filtros['urgente'], FILTER_VALIDATE_BOOLEAN), fn (Builder $q) => $q->where('urgente', true))
            ->orderByDesc('id')
            ->get()
            ->map(fn (SolicitudServicio $solicitud): DatosSolicitudAbierta => $this->datos($solicitud, false, $categorias))
            ->all();
    }

    public function abierta(int $solicitudId, bool $deSancionado = false): ?DatosSolicitudAbierta
    {
        $consulta = $this->consulta();
        $solicitud = ($deSancionado ? $consulta : $this->sinSancionados($consulta))->find($solicitudId);

        return $solicitud === null ? null : $this->datos($solicitud, true);
    }

    /**
     * @param  Builder<SolicitudServicio>  $consulta
     * @return Builder<SolicitudServicio>
     */
    private function deCategoria(Builder $consulta, string $categoria): Builder
    {
        $caso = CategoriaDeCultivo::tryFrom($categoria);
        if ($caso === null) {
            return $consulta->whereRaw('1 = 0');
        }

        return $consulta->whereIn(
            DB::raw('LOWER(cultivo)'),
            Cultivo::query()->where('categoria', $caso->value)->selectRaw('LOWER(nombre)'),
        );
    }

    /**
     * Fuera lo de clientes suspendidos, dados de baja o con restricción vigente (ADR 0058). No se cancela nada: reaparece solo.
     *
     * @param  Builder<SolicitudServicio>  $consulta
     * @return Builder<SolicitudServicio>
     */
    private function sinSancionados(Builder $consulta): Builder
    {
        $restringidas = $this->restricciones->cuentasRestringidas();

        return $consulta->whereHas('cliente', fn (Builder $q) => $q
            ->whereNotIn('estado', [EstadoAprobacion::Suspendido->value, EstadoAprobacion::Baja->value])
            ->whereNotIn('usuario_id', $restringidas));
    }

    /** @return Builder<SolicitudServicio> */
    private function consulta(): Builder
    {
        return SolicitudServicio::query()
            ->with(['cliente', 'terreno.fotos'])
            ->whereIn('estado', [EstadoSolicitud::Abierta->value, EstadoSolicitud::ConOfertas->value])
            ->whereNotNull('precio_ha_propuesto');
    }

    /** @param  array<string, string>  $categorias  categoría del catálogo por nombre de cultivo en minúsculas. */
    private function datos(SolicitudServicio $solicitud, bool $conTerreno, array $categorias = []): DatosSolicitudAbierta
    {
        $terreno = $solicitud->terreno;

        return new DatosSolicitudAbierta(
            id: $solicitud->id,
            estado: $solicitud->estado->value,
            clienteUsuarioId: $solicitud->cliente->usuario_id,
            centro: CentroideDeGeometria::de($terreno->geometria),
            hectareasSolicitadas: $solicitud->hectareas_solicitadas,
            precioHaPropuesto: (string) $solicitud->precio_ha_propuesto,
            departamentoCodigo: $solicitud->departamento_codigo,
            provinciaCodigo: $solicitud->provincia_codigo,
            cultivo: $solicitud->cultivo,
            tipoAplicacion: $solicitud->tipo_aplicacion->value,
            productoIndicado: $solicitud->producto_indicado,
            aportaProducto: $solicitud->aporta_producto->value,
            ventanaDesde: $solicitud->ventana_desde?->toDateString(),
            ventanaHasta: $solicitud->ventana_hasta?->toDateString(),
            urgente: $solicitud->urgente,
            observaciones: $solicitud->observaciones,
            publicadaEn: $solicitud->publicada_en?->toIso8601String(),
            montoEstimado: $solicitud->monto_estimado,
            justificacionPrecio: $solicitud->justificacion_precio,
            fechaLimite: $solicitud->fecha_limite?->toDateString(),
            motivoUrgencia: $solicitud->motivo_urgencia?->value,
            tipoInsumo: $solicitud->tipo_insumo?->value,
            productos: $solicitud->productos ?? [],
            numeroAplicaciones: $solicitud->numero_aplicaciones,
            limpieza: $solicitud->limpieza?->value,
            disposicionLotes: $solicitud->disposicion_lotes?->value,
            detalleHectareas: $solicitud->detalle_hectareas,
            categoriaCultivo: $solicitud->cultivo === null ? null : ($categorias[mb_strtolower($solicitud->cultivo)] ?? null),
            ampliaAOtrosDepartamentos: (bool) $solicitud->amplia_a_otros_departamentos,
            clienteId: $solicitud->cliente_id,
            fotoPortadaUrl: ($portada = $terreno->fotos->first()) === null ? null : GestionarFotosDeTerreno::urls($portada->id, $portada->archivo)['url_media'],
            terreno: $conTerreno ? [
                'nombre' => $terreno->nombre,
                'hectareas' => $terreno->hectareas,
                'geometria' => $terreno->geometria,
                'cultivo' => $terreno->cultivo,
                'referencias_acceso' => $terreno->referencias_acceso,
                'colindantes_sensibles' => $terreno->colindantes_sensibles,
                'acceso_dificil' => $terreno->acceso_dificil,
                'fotos' => $terreno->fotos->map(fn (TerrenoFoto $foto): array => [
                    'id' => $foto->id,
                    'descripcion' => $foto->descripcion,
                    ...GestionarFotosDeTerreno::urls($foto->id, $foto->archivo),
                ])->all(),
            ] : ['nombre' => $terreno->nombre],
        );
    }
}
