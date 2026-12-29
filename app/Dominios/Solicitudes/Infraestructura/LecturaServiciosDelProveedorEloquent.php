<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Calificaciones\Contratos\EstadoDeCalificacionDeLasSolicitudes;
use App\Dominios\Seguridad\Contratos\LecturaContactosDeReferencia;
use App\Dominios\Solicitudes\Aplicacion\VisibilidadDeContactosDeReferencia;
use App\Dominios\Solicitudes\Contratos\LecturaServiciosDelProveedor;
use App\Dominios\Solicitudes\Contratos\ServicioDelProveedor;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** Implementación Eloquent de {@see LecturaServiciosDelProveedor}. */
final class LecturaServiciosDelProveedorEloquent implements LecturaServiciosDelProveedor
{
    public function __construct(
        private readonly LecturaContactosDeReferencia $contactos,
        private readonly VisibilidadDeContactosDeReferencia $visibilidad,
        private readonly EstadoDeCalificacionDeLasSolicitudes $calificaciones) {}

    public function delProveedor(?int $proveedorId, array $equipoIds): array
    {
        if ($proveedorId === null && $equipoIds === []) {
            return [];
        }

        $solicitudes = $this->consultaBase($proveedorId, $equipoIds)
            ->orderByRaw('case when estado in (?, ?) then 0 else 1 end', $this->estadosActivos())
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        return $this->armar($solicitudes);
    }

    public function porId(int $solicitudId, ?int $proveedorId, array $equipoIds): ?ServicioDelProveedor
    {
        if ($proveedorId === null && $equipoIds === []) {
            return null;
        }

        $solicitud = $this->consultaBase($proveedorId, $equipoIds)->whereKey($solicitudId)->first();

        return $solicitud === null ? null : $this->armar(new Collection([$solicitud]))[0];
    }

    /** @return list<string> */
    private function estadosActivos(): array
    {
        return array_map(fn (EstadoSolicitud $estado): string => $estado->value, EstadoSolicitud::conEquipo());
    }

    /**
     * La consulta que comparten la lista y la lectura por id: el alcance de la cuenta y los estados visibles.
     *
     * @param  list<int>  $equipoIds
     * @return Builder<SolicitudServicio>
     */
    private function consultaBase(?int $proveedorId, array $equipoIds): Builder
    {
        $activos = $this->estadosActivos();

        return SolicitudServicio::query()
            ->where(fn (Builder $alcance) => $alcance
                ->when($proveedorId !== null, fn (Builder $consulta) => $consulta->where('proveedor_id', $proveedorId))
                ->when($equipoIds !== [], fn (Builder $consulta) => $consulta->orWhereIn('equipo_id', $equipoIds)))
            ->where(fn (Builder $estado) => $estado
                ->whereIn('estado', [...$activos, EstadoSolicitud::Finalizada->value, EstadoSolicitud::Calificada->value, EstadoSolicitud::EnReclamo->value])
                ->orWhere(fn (Builder $rescindida) => $rescindida
                    ->where('estado', EstadoSolicitud::Cancelada->value)
                    ->whereNotNull('rescindida_por')))
            ->with(['terreno', 'cliente', 'reprogramacionPendiente', 'rescisionMutuaPendiente']);
    }

    /**
     * @param  Collection<int, SolicitudServicio>  $solicitudes
     * @return list<ServicioDelProveedor>
     */
    private function armar(Collection $solicitudes): array
    {
        // La misma regla que `EmitirCalificacion::exigirCalificable()`: el plazo corre desde `finalizada_en` (finalizada o
        // calificada) o `rescindida_en` (rescisión); un servicio en reclamo no se califica.
        $calificaciones = $this->calificaciones->delProveedor($solicitudes->mapWithKeys(fn (SolicitudServicio $solicitud): array => [$solicitud->id => $solicitud->calificableDesde()])->all());

        $contactos = $this->contactos->deCuentas(array_values($solicitudes->map(fn (SolicitudServicio $solicitud): int => $solicitud->cliente->usuario_id)->unique()->all()));

        // Pasado el plazo desde el cierre, el teléfono principal sigue y los de referencia no (ADR 0109).
        $vencidas = $this->visibilidad->vencidas($solicitudes->filter(fn (SolicitudServicio $solicitud): bool => isset($contactos[$solicitud->cliente->usuario_id])));

        return $solicitudes
            ->map(fn (SolicitudServicio $solicitud): ServicioDelProveedor => new ServicioDelProveedor(
                id: $solicitud->id,
                uuidCliente: $solicitud->uuid_cliente,
                estado: $solicitud->estado->value,
                equipoId: (int) $solicitud->equipo_id,
                tipoAplicacion: $solicitud->tipo_aplicacion->value,
                hectareasSolicitadas: $solicitud->hectareas_solicitadas,
                cultivo: $solicitud->cultivo,
                productoIndicado: $solicitud->producto_indicado,
                aportaProducto: $solicitud->aporta_producto->value,
                ventanaDesde: $solicitud->ventana_desde?->toDateString(),
                ventanaHasta: $solicitud->ventana_hasta?->toDateString(),
                urgente: $solicitud->urgente,
                limpieza: $solicitud->limpieza?->value,
                disposicionLotes: $solicitud->disposicion_lotes?->value,
                observaciones: $solicitud->observaciones,
                terreno: [
                    'nombre' => $solicitud->terreno->nombre,
                    'hectareas' => $solicitud->terreno->hectareas,
                    'geometria' => $solicitud->terreno->geometria,
                    'referencias_acceso' => $solicitud->terreno->referencias_acceso,
                    'colindantes_sensibles' => $solicitud->terreno->colindantes_sensibles,
                    'acceso_dificil' => $solicitud->terreno->acceso_dificil,
                ],
                updatedAt: Carbon::parse($solicitud->updated_at)->toIso8601String(),
                precioHaPropuesto: $solicitud->precio_ha_propuesto,
                precioHaAcordado: $solicitud->precio_ha_acordado,
                hectareasEjecutadas: $solicitud->hectareas_ejecutadas,
                porcentajeAvance: $solicitud->porcentaje_avance,
                // El cliente, su teléfono y sus contactos de referencia se entregan solo con el servicio adjudicado (§3.4).
                contacto: ['nombre' => $solicitud->cliente->razon_social, 'telefono' => $solicitud->cliente->telefono],
                contactosDeReferencia: in_array($solicitud->id, $vencidas, true) ? [] : ($contactos[$solicitud->cliente->usuario_id] ?? []),
                detalleHectareas: $solicitud->detalle_hectareas,
                rescindidaPor: $solicitud->rescindida_por?->value,
                // Quien rescindió ve su propio motivo (y las dos partes si fue de mutuo acuerdo); la contraparte, no (decisión del 21/12/2026).
                motivoRescision: in_array($solicitud->rescindida_por?->value, ['proveedor', 'mutuo'], true) ? $solicitud->motivo_rescision : null,
                rescindidaEn: $solicitud->rescindida_en?->toIso8601String(),
                montoFinal: $solicitud->monto_final,
                puedeCalificarCliente: $calificaciones[$solicitud->id]['puede_calificar'] ?? false,
                calificacion: $calificaciones[$solicitud->id] ?? ['puede_calificar' => false, 'vence_en' => null, 'ya_califico' => false],
                inicioDesde: $solicitud->inicio_desde?->toDateString(),
                inicioHasta: $solicitud->inicio_hasta?->toDateString(),
                iniciadaEn: $solicitud->iniciada_en?->toIso8601String(),
                iniciadaPor: $solicitud->iniciada_por,
                rescisionCausa: $solicitud->rescision_causa,
                rescisionTramo: $solicitud->rescision_tramo,
                reprogramacionPendiente: PropuestasPendientes::reprogramacion($solicitud),
                rescisionMutuaPendiente: PropuestasPendientes::rescisionMutua($solicitud),
            ))
            ->all();
    }
}
