<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Calificaciones\Contratos\EstadoDeCalificacionDeLasSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaServiciosDelProveedor;
use App\Dominios\Solicitudes\Contratos\ServicioDelProveedor;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\TipoCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** Implementación Eloquent de {@see LecturaServiciosDelProveedor}. */
final class LecturaServiciosDelProveedorEloquent implements LecturaServiciosDelProveedor
{
    public function __construct(private readonly EstadoDeCalificacionDeLasSolicitudes $calificaciones) {}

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
            ->with(['terreno', 'cliente', 'contacto', 'reprogramacionPendiente', 'rescisionMutuaPendiente']);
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
                // El contacto del cliente se entrega solo con el servicio adjudicado (§3.4): la persona
                // elegida y, sin ella (solicitudes anteriores a los contactos), el cliente mismo.
                contacto: $this->contactoDe($solicitud),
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

    /** @return array{nombre: string, telefono: string|null, cargo: string|null, empresa: string|null} */
    private function contactoDe(SolicitudServicio $solicitud): array
    {
        $cliente = $solicitud->cliente;
        $contacto = $solicitud->contacto;

        if ($contacto === null) {
            return ['nombre' => $cliente->razon_social, 'telefono' => $cliente->telefono, 'cargo' => null, 'empresa' => null];
        }

        return [
            'nombre' => $contacto->nombre,
            'telefono' => $contacto->telefono,
            'cargo' => $contacto->cargo,
            'empresa' => $cliente->tipo === TipoCliente::Empresa ? $cliente->razon_social : null,
        ];
    }
}
