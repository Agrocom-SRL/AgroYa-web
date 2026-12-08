<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\MontoDelServicio;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Contratos\DatosSolicitudNegociable;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;
use App\Dominios\Solicitudes\Contratos\SolicitudNoNegociable;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;

/**
 * Implementa {@see PasosDeSolicitud} sobre {@see MaquinaEstadosSolicitud}
 * (invariante 7 de CLAUDE.md): ningún `estado = ...` suelto, y cada paso deja su
 * fila de historial con origen, autor y motivo. Se llama dentro de la transacción
 * de quien decide; la máquina vuelve a bloquear la fila, así que dos decisiones
 * simultáneas no se pisan.
 */
final class PasosDeSolicitudPorMaquina implements PasosDeSolicitud
{
    public function __construct(private readonly MaquinaEstadosSolicitud $estados) {}

    public function datos(int $solicitudId, bool $bloquear = false): ?DatosSolicitudNegociable
    {
        $consulta = SolicitudServicio::query()->with(['cliente', 'terreno']);
        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        $solicitud = $consulta->find($solicitudId);

        return $solicitud === null ? null : new DatosSolicitudNegociable(
            id: $solicitud->id,
            estado: $solicitud->estado->value,
            clienteId: $solicitud->cliente_id,
            clienteUsuarioId: $solicitud->cliente->usuario_id,
            proveedorId: $solicitud->proveedor_id,
            equipoId: $solicitud->equipo_id,
            ofertaAdjudicadaId: $solicitud->oferta_adjudicada_id,
            tipoAplicacion: $solicitud->tipo_aplicacion->value,
            hectareasSolicitadas: $solicitud->hectareas_solicitadas,
            precioHaPropuesto: $solicitud->precio_ha_propuesto,
            precioHaAcordado: $solicitud->precio_ha_acordado,
            montoEstimado: $solicitud->monto_estimado,
            montoFinal: $solicitud->monto_final,
            hectareasEjecutadas: $solicitud->hectareas_ejecutadas,
            porcentajeAvance: $solicitud->porcentaje_avance,
            ventanaDesde: $solicitud->ventana_desde?->toDateString(),
            ventanaHasta: $solicitud->ventana_hasta?->toDateString(),
            departamentoCodigo: $solicitud->departamento_codigo,
            finalizadaEn: $solicitud->finalizada_en?->toIso8601String(),
            terrenoNombre: $solicitud->terreno?->nombre,
        );
    }

    public function marcarConOfertas(int $solicitudId): void
    {
        $solicitud = SolicitudServicio::query()->findOrFail($solicitudId);

        if ($solicitud->estado === EstadoSolicitud::Abierta) {
            $this->paso($solicitud, EstadoSolicitud::ConOfertas, ActorSolicitud::Sistema, null, null);
        }
    }

    public function reabrirSinOfertas(int $solicitudId): void
    {
        $solicitud = SolicitudServicio::query()->findOrFail($solicitudId);

        if ($solicitud->estado === EstadoSolicitud::ConOfertas) {
            $this->paso($solicitud, EstadoSolicitud::Abierta, ActorSolicitud::Sistema, null, null);
        }
    }

    public function adjudicar(int $solicitudId, int $proveedorId, int $equipoId, int $ofertaId, string $precioHaAcordado, string $origen, ?int $actorUsuarioId): void
    {
        $solicitud = SolicitudServicio::query()->findOrFail($solicitudId);

        $this->paso($solicitud, EstadoSolicitud::Adjudicada, ActorSolicitud::from($origen), $actorUsuarioId, null, [
            'proveedor_id' => $proveedorId,
            'equipo_id' => $equipoId,
            'oferta_adjudicada_id' => $ofertaId,
            'precio_ha_acordado' => $precioHaAcordado,
            'monto_estimado' => MontoDelServicio::monto($solicitud->hectareas_solicitadas, $precioHaAcordado),
            'adjudicada_en' => Carbon::now(),
            // El rango de inicio se congela al adjudicar, como el precio (ADR 0058): sale de la fecha deseada del cliente.
            'inicio_desde' => $solicitud->ventana_desde,
            'inicio_hasta' => $solicitud->ventana_hasta,
        ]);
    }

    public function equipoOcupado(int $equipoId, ?string $ventanaDesde, ?string $ventanaHasta, int $exceptoSolicitudId): bool
    {
        // Sin fecha deseada no hay rango que comparar: el cruce de fechas no aplica.
        if ($ventanaDesde === null || $ventanaHasta === null) {
            return false;
        }

        return SolicitudServicio::query()
            ->where('equipo_id', $equipoId)
            ->whereKeyNot($exceptoSolicitudId)
            ->whereIn('estado', [EstadoSolicitud::Adjudicada->value, EstadoSolicitud::EnEjecucion->value])
            ->whereDate('ventana_desde', '<=', $ventanaHasta)
            ->whereDate('ventana_hasta', '>=', $ventanaDesde)
            ->exists();
    }

    /** @param  array<string, mixed>  $cambios */
    private function paso(SolicitudServicio $solicitud, EstadoSolicitud $hacia, ActorSolicitud $origen, ?int $actorUsuarioId, ?string $motivo, array $cambios = []): void
    {
        try {
            $this->estados->transicionar($solicitud, $hacia, $origen, $actorUsuarioId, $motivo, $cambios);
        } catch (TransicionSolicitudNoPermitida) {
            throw SolicitudNoNegociable::enEstado($solicitud->fresh()?->estado->value ?? $solicitud->estado->value, $hacia->value);
        }
    }
}
