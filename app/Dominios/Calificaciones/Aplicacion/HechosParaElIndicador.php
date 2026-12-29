<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\EstadoCalificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Indicadores\Contratos\CalificacionRecibida;
use App\Dominios\Indicadores\Contratos\FuenteDeCalificaciones;
use App\Dominios\Indicadores\Contratos\FuenteDeHechos;
use App\Dominios\Indicadores\Contratos\HechoDeRiesgo;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/** Rescisiones firmes y calificaciones visibles de una cuenta, para el indicador de color (ADR 0111). */
final class HechosParaElIndicador implements FuenteDeCalificaciones, FuenteDeHechos
{
    public function hechos(SujetoDelIndicador $sujeto, DateTimeInterface $desde): array
    {
        return array_values(Penalizacion::query()->with('resolucion')
            ->where('cuenta_usuario_id', $sujeto->usuarioId)
            ->where('created_at', '>=', $desde)
            ->get()
            ->filter(fn (Penalizacion $p): bool => $p->estadoEfectivo() === 'firme' && $p->puntos > 0)
            ->map(fn (Penalizacion $p): HechoDeRiesgo => new HechoDeRiesgo(
                'rescision',
                $p->created_at,
                $p->solicitud_id,
                $p->parte === 'cliente' ? "proveedor:{$p->proveedor_id}" : "cliente:{$p->cliente_id}",
                $p->puntos,
                'panel.solicitudes.show',
                $p->solicitud_id,
            ))
            ->all());
    }

    public function recibidas(SujetoDelIndicador $sujeto, DateTimeInterface $desde): array
    {
        $suyos = array_filter(['cliente' => $sujeto->clienteId, 'proveedor' => $sujeto->proveedorId, 'operador' => $sujeto->operadorId]);

        if ($suyos === []) {
            return [];
        }

        return array_values(Calificacion::query()
            ->where('estado', EstadoCalificacion::Visible->value)
            ->where('created_at', '>=', $desde)
            ->where(function (Builder $consulta) use ($suyos): void {
                foreach ($suyos as $tipo => $id) {
                    $consulta->orWhere(fn (Builder $q) => $q->where('sujeto_tipo', $tipo)->where('sujeto_id', $id));
                }
            })
            ->get()
            ->map(fn (Calificacion $c): CalificacionRecibida => new CalificacionRecibida(
                $c->estrellas,
                $c->solicitud_id,
                $c->sujeto_tipo->value === 'cliente' ? "proveedor:{$c->proveedor_id}" : "cliente:{$c->cliente_id}",
                $c->getAttribute('created_at'),
            ))
            ->all());
    }
}
