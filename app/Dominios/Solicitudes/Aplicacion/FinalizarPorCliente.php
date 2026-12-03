<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\MontoDelServicio;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizadaPorCliente;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El cliente da por finalizado el servicio (`POST /solicitudes/{id}/finalizar`, ADR 0052):
 * `adjudicada` o `en_ejecucion` pasa a `finalizada` sin que la app registre la ejecución en el
 * lote. El servidor congela el monto con decimal exacto: `monto_final` = hectáreas solicitadas por
 * el precio acordado; `hectareas_ejecutadas` queda igual a las solicitadas y `porcentaje_avance`
 * en 100, para que el monto siga siendo hectáreas ejecutadas por precio acordado. Abre el plazo de
 * calificación (`finalizada_en`) igual que el cierre del operador. Solo el cliente de la solicitud
 * (un id ajeno es 404, invariante 5 de CLAUDE.md).
 */
final class FinalizarPorCliente
{
    public function __construct(
        private readonly ObtenerSolicitudDelCliente $solicitudes,
        private readonly MaquinaEstadosSolicitud $estados,
    ) {}

    /**
     * @throws SolicitudInvalida `solicitudAjena` (404)
     * @throws EstadoNoPermiteAccion 409 si ya no está `adjudicada` ni `en_ejecucion`
     */
    public function ejecutar(int $usuarioId, int $solicitudId): SolicitudServicio
    {
        $propia = $this->solicitudes->ejecutar($usuarioId, $solicitudId);

        $finalizada = DB::transaction(function () use ($propia, $usuarioId): SolicitudServicio {
            /** @var SolicitudServicio $actual */
            $actual = SolicitudServicio::query()->lockForUpdate()->findOrFail($propia->id);

            if (! in_array($actual->estado, [EstadoSolicitud::Adjudicada, EstadoSolicitud::EnEjecucion], true) || $actual->precio_ha_acordado === null) {
                throw EstadoNoPermiteAccion::finalizar();
            }

            $hectareas = (string) $actual->hectareas_solicitadas;

            return $this->estados->transicionar($actual, EstadoSolicitud::Finalizada, ActorSolicitud::Cliente, $usuarioId, null, [
                'hectareas_ejecutadas' => $hectareas,
                'porcentaje_avance' => MontoDelServicio::porcentaje($hectareas, $hectareas),
                'monto_final' => MontoDelServicio::monto($hectareas, (string) $actual->precio_ha_acordado),
                'finalizada_en' => Carbon::now(),
            ]);
        });

        event(new SolicitudFinalizadaPorCliente($finalizada->id, $usuarioId, $finalizada->proveedor_id, (string) $finalizada->monto_final));

        return $finalizada->load(['terreno', 'contacto', 'historial']);
    }
}
