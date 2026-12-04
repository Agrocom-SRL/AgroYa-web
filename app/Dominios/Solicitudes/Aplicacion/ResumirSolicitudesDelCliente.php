<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * El resumen del historial del cliente (`resumen` de `GET /solicitudes`): hectáreas fumigadas, hectáreas por
 * mes de los últimos 12 meses y cuántas solicitudes entran en cada filtro. Se calcula sobre TODAS las
 * solicitudes del cliente, no sobre la página que se pide, con la misma definición que usa la app:
 *
 * - `todas`: todas.
 * - `activas`: las que siguen vivas, es decir, todas menos `calificada` y `cancelada`.
 * - `terminadas`: `finalizada` y `calificada` (el trabajo ya se hizo).
 *
 * Las hectáreas fumigadas son las ejecutadas de las terminadas; cada una cuenta en el mes de su fecha
 * deseada (`ventana_desde`) o, si no pidió fecha, en el de su creación. Decimal exacto, nunca `float`.
 */
final class ResumirSolicitudesDelCliente
{
    public const int MESES = 12;

    public function __construct(private readonly ClienteDeLaCuenta $clientes) {}

    /**
     * @return array{
     *     hectareas_fumigadas: string,
     *     hectareas_por_mes: list<array{mes: string, hectareas: string}>,
     *     conteos: array{todas: int, activas: int, terminadas: int}
     * }
     */
    public function ejecutar(int $usuarioId, ?Carbon $hoy = null): array
    {
        $cliente = $this->clientes->resolver($usuarioId);
        $hoy ??= Carbon::now();

        $porEstado = SolicitudServicio::query()
            ->where('cliente_id', $cliente->id)
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado')
            ->map(fn ($total): int => (int) $total)
            ->all();

        $suma = fn (array $estados): int => array_sum(array_intersect_key($porEstado, array_flip($estados)));
        $terminales = [EstadoSolicitud::Calificada->value, EstadoSolicitud::Cancelada->value];
        $terminadas = [EstadoSolicitud::Finalizada->value, EstadoSolicitud::Calificada->value];

        $total = BigDecimal::zero();
        $porMes = [];
        for ($i = self::MESES - 1; $i >= 0; $i--) {
            $porMes[$hoy->copy()->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m')] = BigDecimal::zero();
        }

        SolicitudServicio::query()
            ->where('cliente_id', $cliente->id)
            ->whereIn('estado', $terminadas)
            ->get(['id', 'hectareas_ejecutadas', 'ventana_desde', 'created_at'])
            ->each(function (SolicitudServicio $solicitud) use (&$total, &$porMes): void {
                $hectareas = BigDecimal::of($solicitud->hectareas_ejecutadas ?? '0');
                $total = $total->plus($hectareas);

                $mes = ($solicitud->ventana_desde ?? $solicitud->created_at)?->format('Y-m');
                if ($mes !== null && isset($porMes[$mes])) {
                    $porMes[$mes] = $porMes[$mes]->plus($hectareas);
                }
            });

        $filas = [];
        foreach ($porMes as $mes => $hectareas) {
            $filas[] = ['mes' => $mes, 'hectareas' => (string) $hectareas->toScale(4, RoundingMode::HalfUp)];
        }

        return [
            'hectareas_fumigadas' => (string) $total->toScale(4, RoundingMode::HalfUp),
            'hectareas_por_mes' => $filas,
            'conteos' => [
                'todas' => array_sum($porEstado),
                'activas' => array_sum($porEstado) - $suma($terminales),
                'terminadas' => $suma($terminadas),
            ],
        ];
    }
}
