<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Calificaciones\Dominio\NivelDeReincidencia;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Restriccion;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use Illuminate\Support\Carbon;

/**
 * La reincidencia de una cuenta (ADR 0058, punto 7): los puntos de sus penalizaciones firmes en los últimos 90 días, el nivel
 * que eso implica y la restricción que un administrador confirmó. La reincidencia es de la cuenta que rescindió, no de toda
 * su empresa. Las penalizaciones provisionales no suman hasta que un administrador las confirma; las exoneradas, nunca.
 */
final class ReincidenciaDeLaCuenta implements RestriccionesDeCuenta
{
    public function __construct(private readonly ParametrosDePenalizacion $parametros) {}

    public function puntosFirmes(int $usuarioId, ?Carbon $ahora = null): int
    {
        $desde = ($ahora ?? Carbon::now())->copy()->subDays($this->parametros->ventanaReincidenciaDias());

        return (int) Penalizacion::query()->with('resolucion')
            ->where('cuenta_usuario_id', $usuarioId)
            ->where('created_at', '>=', $desde)
            ->get()
            ->filter(fn (Penalizacion $p): bool => $p->estadoEfectivo() === 'firme')
            ->sum('puntos');
    }

    public function nivel(int $usuarioId): NivelDeReincidencia
    {
        return $this->parametros->nivelDe($this->puntosFirmes($usuarioId));
    }

    /** 3 o más puntos firmes: sin primera oleada y al final de su grupo en el comparador. */
    public function tienePrioridadBaja(int $usuarioId): bool
    {
        return $this->puntosFirmes($usuarioId) >= $this->parametros->cortes()['prioridad_baja'];
    }

    public function restriccionVigente(int $usuarioId, ?Carbon $ahora = null): ?array
    {
        $ahora ??= Carbon::now();

        $restricciones = Restriccion::query()->where('cuenta_usuario_id', $usuarioId)->with('resoluciones')->orderByDesc('id')->get();

        foreach ($restricciones as $restriccion) {
            $ultima = $restriccion->resoluciones->last();

            if ($ultima === null || $ultima->decision !== 'confirmada') {
                continue;
            }

            if ($ultima->hasta === null || $ultima->hasta->greaterThan($ahora)) {
                return [
                    'restriccion_id' => $restriccion->id,
                    'nivel' => $restriccion->nivel,
                    'desde' => $ultima->desde?->toIso8601String(),
                    'hasta' => $ultima->hasta?->toIso8601String(),
                    'motivo' => $ultima->motivo,
                ];
            }
        }

        return null;
    }

    public function cuentasRestringidas(): array
    {
        $candidatas = Restriccion::query()
            ->whereHas('resoluciones', fn ($q) => $q->where('decision', 'confirmada'))
            ->distinct()->pluck('cuenta_usuario_id');

        return array_values($candidatas
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $this->restriccionVigente($id) !== null)
            ->all());
    }

    public function resumenDeLaCuenta(int $usuarioId): array
    {
        $puntos = $this->puntosFirmes($usuarioId);

        return ['puntos_90d' => $puntos, 'nivel' => $this->parametros->nivelDe($puntos)->value, 'restriccion' => $this->restriccionVigente($usuarioId)];
    }

    public function exigirSinRestriccion(int $usuarioId): void
    {
        $restriccion = $this->restriccionVigente($usuarioId);

        if ($restriccion !== null) {
            throw new CuentaRestringida($restriccion['nivel'], $restriccion['hasta'], $restriccion['motivo']);
        }
    }

    /** Cuántas suspensiones confirmadas tuvo la cuenta en la ventana de la segunda suspensión. */
    public function suspensionesRecientes(int $usuarioId, ?Carbon $ahora = null): int
    {
        $desde = ($ahora ?? Carbon::now())->copy()->subDays($this->parametros->segundaSuspensionDias());

        return Restriccion::query()->where('cuenta_usuario_id', $usuarioId)->where('nivel', 'suspension')->with('resoluciones')->get()
            ->filter(fn (Restriccion $r): bool => $r->resoluciones->contains(fn ($res): bool => $res->decision === 'confirmada' && $res->created_at >= $desde))
            ->count();
    }
}
