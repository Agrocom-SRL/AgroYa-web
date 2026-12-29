<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\EstadoCalificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Restriccion;
use App\Dominios\Indicadores\Contratos\HistorialDeCuenta;
use App\Dominios\Indicadores\Contratos\PendientesDeModeracion;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use Illuminate\Database\Eloquent\Builder;

/** Lo que Mercado › Calificaciones muestra de este módulo fuera de sus propias pantallas. */
final class ConductaDeLaCuenta implements HistorialDeCuenta, PendientesDeModeracion
{
    private const ULTIMAS = 20;

    public function calificaciones(SujetoDelIndicador $sujeto): array
    {
        $suyos = array_filter(['cliente' => $sujeto->clienteId, 'proveedor' => $sujeto->proveedorId, 'operador' => $sujeto->operadorId]);

        if ($suyos === []) {
            return [];
        }

        return array_values(Calificacion::query()
            ->where(function (Builder $consulta) use ($suyos): void {
                foreach ($suyos as $tipo => $id) {
                    $consulta->orWhere(fn (Builder $q) => $q->where('sujeto_tipo', $tipo)->where('sujeto_id', $id));
                }
            })
            ->orderByDesc('id')
            ->limit(self::ULTIMAS)
            ->get()
            ->map(fn (Calificacion $c): array => [
                'fecha' => $c->getAttribute('created_at'),
                'estrellas' => $c->estrellas,
                'estado' => $c->estado->value,
                'solicitud_id' => $c->solicitud_id,
            ])
            ->all());
    }

    public function penalizaciones(SujetoDelIndicador $sujeto): array
    {
        return array_values(Penalizacion::query()->with('resolucion')
            ->where('cuenta_usuario_id', $sujeto->usuarioId)
            ->orderByDesc('id')
            ->limit(self::ULTIMAS)
            ->get()
            ->map(fn (Penalizacion $p): array => [
                'fecha' => $p->created_at,
                'motivo' => $p->motivo,
                'puntos' => $p->puntos,
                'estado' => $p->estadoEfectivo(),
                'solicitud_id' => $p->solicitud_id,
            ])
            ->all());
    }

    public function porModerar(): int
    {
        return Calificacion::query()->where('estado', EstadoCalificacion::EnModeracion->value)->count();
    }

    public function porResolver(): int
    {
        return Penalizacion::query()->where('estado', 'provisional')->whereDoesntHave('resolucion')->count()
            + Restriccion::query()->whereDoesntHave('resoluciones')->count();
    }
}
