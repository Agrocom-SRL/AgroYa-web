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

    /** 3 o más puntos firmes: insignia de cumplimiento bajo; no cambia avisos ni orden (ADR 0113). */
    public function tienePrioridadBaja(int $usuarioId): bool
    {
        return $this->puntosFirmes($usuarioId) >= $this->parametros->cortes()['prioridad_baja'];
    }

    public function restriccionVigente(int $usuarioId, ?Carbon $ahora = null): ?array
    {
        $ahora ??= Carbon::now();

        $restricciones = Restriccion::query()->where('cuenta_usuario_id', $usuarioId)->with('resoluciones')->orderByDesc('id')->get();

        return $this->primeraVigente($restricciones, $ahora);
    }

    /**
     * La regla de vigencia, en un solo lugar: manda la última resolución, confirmada y sin vencer.
     *
     * @param  iterable<Restriccion>  $restricciones
     * @return array{restriccion_id: int, nivel: string, desde: ?string, hasta: ?string, motivo: string}|null
     */
    private function primeraVigente(iterable $restricciones, Carbon $ahora): ?array
    {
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
        $ahora = Carbon::now();

        // Una sola carga (restricciones y sus resoluciones), sin preguntar cuenta por cuenta.
        return array_values(Restriccion::query()
            ->whereHas('resoluciones', fn ($q) => $q->where('decision', 'confirmada'))
            ->with('resoluciones')
            ->get()
            ->groupBy('cuenta_usuario_id')
            ->filter(fn ($deLaCuenta): bool => $this->primeraVigente($deLaCuenta, $ahora) !== null)
            ->keys()
            ->map(fn ($id): int => (int) $id)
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
