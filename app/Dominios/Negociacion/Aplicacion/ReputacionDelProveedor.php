<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Cancelacion;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Reputación del proveedor (`GET /reputacion`, `negociacion-contrato.md` §3.5): su
 * calificación y su tasa de cancelación (cancelaciones y rescisiones tras adjudicar sobre
 * servicios adjudicados, en los últimos 90 días; una solicitud cuenta una vez). Sin sanciones ni tasa de aceptación: si una
 * cifra pasa el umbral, solo se alerta al panel y decide el administrador. Informa también
 * sus rescisiones (ADR 0052): servicios adjudicados o en ejecución que rescindió, que ya
 * cuentan como una calificación de 1 estrella en su promedio.
 */
final class ReputacionDelProveedor
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly ParametrosDeNegociacion $parametros,
        private readonly PenalizacionesPorRescision $penalizaciones,
    ) {}

    /** @return array{proveedor: DatosProveedor, tasa_cancelacion: string, adjudicadas: int, canceladas: int, alerta_cancelacion: bool, rescisiones: int} */
    public function deLaCuenta(int $usuarioId): array
    {
        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId)
            ?? throw NegociacionInvalida::ajeno('sin_proveedor');

        return ['proveedor' => $proveedor, ...$this->tasa($proveedor->id), 'rescisiones' => $this->penalizaciones->rescisionesDelProveedor($proveedor->id)];
    }

    /** @return array{tasa_cancelacion: string, adjudicadas: int, canceladas: int, alerta_cancelacion: bool} */
    public function tasa(int $proveedorId): array
    {
        $desde = Carbon::now()->subDays($this->parametros->ventanaCancelacionDias());

        // Tras adjudicar cancelar responde `usar_rescindir`: la salida es la rescisión (ADR 0052), que se
        // registra aparte. Una solicitud cuenta una sola vez aunque figure en las dos tablas.
        $salidas = array_values(array_unique([
            ...Cancelacion::query()->where('proveedor_id', $proveedorId)->where('parte', 'proveedor')->where('created_at', '>=', $desde)->pluck('solicitud_id')->map(fn ($id): int => (int) $id)->all(),
            ...$this->penalizaciones->solicitudesRescindidasPorProveedor($proveedorId, $desde),
        ]));
        $canceladas = count($salidas);
        $vigentes = Oferta::query()->where('proveedor_id', $proveedorId)->where('estado', EstadoOferta::Aceptada->value)->where('respondida_en', '>=', $desde)
            ->whereNotIn('solicitud_id', $salidas)->count();
        $adjudicadas = $vigentes + $canceladas;

        $tasa = $adjudicadas === 0
            ? BigDecimal::zero()
            : BigDecimal::of($canceladas)->dividedBy($adjudicadas, 4, RoundingMode::HalfUp);

        return [
            'tasa_cancelacion' => (string) $tasa->toScale(4),
            'adjudicadas' => $adjudicadas,
            'canceladas' => $canceladas,
            'alerta_cancelacion' => $adjudicadas > 0 && $tasa->isGreaterThanOrEqualTo(BigDecimal::of($this->parametros->umbralCancelacion())),
        ];
    }
}
