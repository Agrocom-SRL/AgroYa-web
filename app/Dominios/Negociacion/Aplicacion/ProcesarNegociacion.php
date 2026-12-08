<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Aplicacion\MaquinaEstados\MaquinaEstadosOferta;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lo que el reloj hace por la negociación (`negociacion:procesar`, cada minuto;
 * `negociacion-contrato.md` §1): vence las ofertas cuya vigencia pasó y reevalúa las
 * solicitudes que se quedaron sin ofertas vigentes. La solicitud misma no vence: sigue en
 * el mercado hasta que se adjudica o el cliente la cancela. Idempotente: correrlo dos veces
 * seguidas no repite nada, y un fallo en una solicitud se reporta sin detener a las demás.
 */
final class ProcesarNegociacion
{
    public function __construct(
        private readonly PasosDeSolicitud $solicitudes,
        private readonly MaquinaEstadosOferta $estados,
        private readonly Negociar $negociar,
        private readonly Avisador $avisos,
        private readonly LecturaProveedores $proveedores,
    ) {}

    /** @return array{ofertas_vencidas: int} */
    public function ejecutar(?Carbon $ahora = null): array
    {
        $ahora ??= Carbon::now();
        $vencidas = 0;

        $solicitudesAfectadas = [];

        // Cada oferta vence en su propia transacción, con la solicitud bloqueada primero
        // (invariante 12) y por la máquina de estados, que deja el rastro en la bitácora.
        $this->vencerOfertasUnaPorUna($ahora, $vencidas, $solicitudesAfectadas);

        foreach (array_keys($solicitudesAfectadas) as $solicitudId) {
            try {
                DB::transaction(function () use ($solicitudId): void {
                    $this->solicitudes->datos($solicitudId, true);
                    $this->negociar->reabrirSiNoQuedan($solicitudId);
                });
            } catch (Throwable $error) {
                report($error);
            }
        }

        return ['ofertas_vencidas' => $vencidas];
    }

    /** @param  array<int, bool>  $solicitudesAfectadas */
    private function vencerOfertasUnaPorUna(Carbon $ahora, int &$vencidas, array &$solicitudesAfectadas): void
    {
        Oferta::query()->where('estado', EstadoOferta::Vigente->value)->where('vence_en', '<=', $ahora)->orderBy('id')->each(function (Oferta $oferta) use (&$vencidas, &$solicitudesAfectadas): void {
            try {
                DB::transaction(function () use ($oferta, &$vencidas, &$solicitudesAfectadas): void {
                    $solicitud = $this->solicitudes->datos($oferta->solicitud_id, true);
                    $actual = Oferta::query()->lockForUpdate()->find($oferta->id);

                    if ($actual !== null && $actual->estado === EstadoOferta::Vigente) {
                        $this->estados->transicionar($actual, EstadoOferta::Vencida);
                        $vencidas++;
                        $solicitudesAfectadas[$oferta->solicitud_id] = true;

                        if ($solicitud !== null) {
                            $this->avisos->avisar('oferta_vencida', "oferta_vencida:{$actual->id}", ['solicitud' => $actual->solicitud_id], $actual->solicitud_id, [$solicitud->clienteUsuarioId, ...$this->proveedores->usuariosDeAviso($actual->proveedor_id)], 'ofertas');
                        }
                    }
                });
            } catch (Throwable $error) {
                report($error);
            }
        });
    }
}
