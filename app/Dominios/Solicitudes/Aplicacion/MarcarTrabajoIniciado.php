<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosReprogramacion;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cualquiera de las dos partes marca «Trabajo iniciado» a mano (`POST /solicitudes/{id}/iniciado`, ADR 0058, punto 3): la
 * solicitud pasa de `adjudicada` a `en_ejecucion` con `iniciada_en`, quién la marcó y su cuenta; la otra parte lo ve y se le
 * avisa. El sistema NUNCA da por iniciado un trabajo porque llegó la fecha. Desde ahí, rescindir es del tramo `iniciada`.
 */
final class MarcarTrabajoIniciado
{
    public function __construct(
        private readonly MaquinaEstadosSolicitud $estados,
        private readonly PartesDelServicio $partes,
        private readonly MaquinaEstadosReprogramacion $reprogramaciones,
    ) {}

    /**
     * @throws SolicitudInvalida `solicitudAjena` (404)
     * @throws EstadoNoPermiteAccion 409 `ya_iniciada` o `estado_no_permite_iniciar`
     */
    public function ejecutar(int $usuarioId, int $solicitudId): SolicitudServicio
    {
        $resultado = DB::transaction(function () use ($usuarioId, $solicitudId): array {
            /** @var SolicitudServicio|null $actual */
            $actual = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

            if ($actual === null) {
                throw SolicitudInvalida::solicitudAjena();
            }

            $parte = $this->partes->de($actual, $usuarioId);

            if ($actual->estado === EstadoSolicitud::EnEjecucion || $actual->iniciada_en !== null) {
                throw EstadoNoPermiteAccion::con('ya_iniciada');
            }

            if ($actual->estado !== EstadoSolicitud::Adjudicada) {
                throw EstadoNoPermiteAccion::con('estado_no_permite_iniciar');
            }

            $iniciada = $this->estados->transicionar($actual, EstadoSolicitud::EnEjecucion, ActorSolicitud::from($parte), $usuarioId, null, [
                'iniciada_en' => Carbon::now(),
                'iniciada_por' => $parte,
                'iniciada_por_usuario_id' => $usuarioId,
            ]);

            // Una propuesta de nuevo inicio ya no tiene objeto.
            $this->reprogramaciones->vencerPendientes($iniciada->id);

            event(new AvisoDeCuenta('trabajo_iniciado', "trabajo_iniciado:{$iniciada->id}", ['solicitud' => $iniciada->id], $iniciada->id, $this->partes->usuariosDeLaContraparte($actual, $parte)));

            return [$iniciada];
        });

        return $resultado[0]->load(['terreno', 'historial', 'reprogramacionPendiente', 'rescisionMutuaPendiente']);
    }
}
