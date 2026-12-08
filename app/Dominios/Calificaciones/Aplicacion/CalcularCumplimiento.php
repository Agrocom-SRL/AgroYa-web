<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Contratos\CumplimientoDeLasPartes;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Solicitudes\Contratos\LecturaTrabajosTerminados;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Cumplimiento = terminados / (terminados + rescindidos por la parte) sobre los últimos 20 trabajos cerrados (ADR 0058,
 * punto 6). Una rescisión exonerada o trasladada a la contraparte no cuenta; la del mutuo acuerdo no deja penalización, así
 * que tampoco; la rescindida por la otra parte no es del que la sufre. Decimal exacto, nunca `float`.
 */
final class CalcularCumplimiento implements CumplimientoDeLasPartes
{
    public function __construct(
        private readonly LecturaTrabajosTerminados $terminados,
        private readonly ParametrosDePenalizacion $parametros,
        private readonly ReincidenciaDeLaCuenta $reincidencia,
    ) {}

    public function deCliente(int $clienteId, ?int $cuentaUsuarioId = null): array
    {
        return $this->calcular('cliente', $clienteId, $cuentaUsuarioId);
    }

    public function deProveedor(int $proveedorId, ?int $cuentaUsuarioId = null): array
    {
        return $this->calcular('proveedor', $proveedorId, $cuentaUsuarioId);
    }

    /** @return array{porcentaje: ?string, trabajos: int, nivel: string} */
    private function calcular(string $parte, int $id, ?int $cuentaUsuarioId): array
    {
        $ventana = $this->parametros->ventanaCumplimiento();

        $cierres = array_map(fn (string $fecha): array => [Carbon::parse($fecha)->getTimestamp(), true], $this->terminados->fechasDeCierre($parte, $id, $ventana));

        $rescisiones = Penalizacion::query()->vigentes()
            ->where('parte', $parte)
            ->where($parte === 'cliente' ? 'cliente_id' : 'proveedor_id', $id)
            ->orderByDesc('created_at')
            ->limit($ventana)
            ->get(['created_at'])
            ->map(fn (Penalizacion $p): array => [$p->created_at->getTimestamp(), false])
            ->all();

        $todos = [...$cierres, ...$rescisiones];
        usort($todos, fn (array $a, array $b): int => $b[0] <=> $a[0]);
        $recientes = array_slice($todos, 0, $ventana);

        $trabajos = count($recientes);
        $cumplidos = count(array_filter($recientes, fn (array $t): bool => $t[1]));
        $visible = $trabajos >= $this->parametros->minimoCumplimiento();

        $porcentaje = $visible
            ? (string) BigDecimal::of($cumplidos * 100)->dividedBy($trabajos, 2, RoundingMode::HalfUp)->toScale(2)
            : null;

        $nivel = ! $visible ? 'nuevo' : 'normal';
        if ($cuentaUsuarioId !== null && $this->reincidencia->tienePrioridadBaja($cuentaUsuarioId)) {
            $nivel = 'bajo';
        }

        return ['porcentaje' => $porcentaje, 'trabajos' => $trabajos, 'nivel' => $nivel];
    }
}
