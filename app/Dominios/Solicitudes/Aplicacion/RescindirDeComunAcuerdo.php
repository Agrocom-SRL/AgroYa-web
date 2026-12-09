<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosRescisionMutua;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\TransicionesPropuesta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\RescisionMutua;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Terminar el trabajo de común acuerdo (ADR 0058, punto 5): una parte lo propone y la otra lo confirma en 48 h. Confirmado,
 * el trabajo queda `cancelada` con `rescindida_por = mutuo`, SIN penalización para nadie y sin plazo de calificación. Si la
 * otra parte rechaza o no responde, quien propuso puede rescindir por la vía normal. Solo con el trabajo adjudicado o en
 * ejecución; una propuesta a la vez.
 */
final class RescindirDeComunAcuerdo
{
    public function __construct(
        private readonly MaquinaEstadosSolicitud $estados,
        private readonly PartesDelServicio $partes,
        private readonly MaquinaEstadosRescisionMutua $propuestas,
    ) {}

    /**
     * @throws SolicitudInvalida `solicitudAjena` (404); `motivoRequerido` (422)
     * @throws EstadoNoPermiteAccion 409 `estado_no_permite_rescindir` o `rescision_mutua_pendiente`
     */
    public function proponer(int $usuarioId, int $solicitudId, string $motivo): SolicitudServicio
    {
        $motivo = TextoLibre::sanear($motivo);

        if ($motivo === null || mb_strlen($motivo) < RescindirSolicitud::MOTIVO_MIN || mb_strlen($motivo) > RescindirSolicitud::MOTIVO_MAX) {
            throw SolicitudInvalida::motivoRequerido();
        }

        DB::transaction(function () use ($usuarioId, $solicitudId, $motivo): void {
            /** @var SolicitudServicio|null $solicitud */
            $solicitud = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

            if ($solicitud === null) {
                throw SolicitudInvalida::solicitudAjena();
            }

            $parte = $this->partes->de($solicitud, $usuarioId);

            if (! $solicitud->estado->admiteRescision()) {
                throw EstadoNoPermiteAccion::rescindir();
            }

            $this->propuestas->vencerPendientes($solicitud->id, soloConPlazoCumplido: true);

            if (RescisionMutua::query()->where('solicitud_id', $solicitud->id)->where('estado', 'pendiente')->exists()) {
                throw EstadoNoPermiteAccion::con('rescision_mutua_pendiente');
            }

            $propuesta = $this->propuestas->crear([
                'solicitud_id' => $solicitud->id,
                'propuesta_por' => $parte,
                'proponente_usuario_id' => $usuarioId,
                'motivo' => $motivo,
                'vence_en' => Carbon::now()->addHours((int) config('penalizaciones.rescision_mutua_horas', 48)),
            ]);

            event(new AvisoDeCuenta('rescision_mutua_propuesta', "rescision_mutua_propuesta:{$propuesta->id}", ['solicitud' => $solicitud->id], $solicitud->id, $this->partes->usuariosDeLaContraparte($solicitud, $parte)));
        });

        return SolicitudServicio::query()->with(['terreno', 'historial', 'reprogramacionPendiente', 'rescisionMutuaPendiente'])->findOrFail($solicitudId);
    }

    /**
     * La otra parte confirma (`true`) o rechaza (`false`). Devuelve la solicitud (rescindida si se confirmó).
     *
     * @throws SolicitudInvalida `solicitudAjena` (404)
     * @throws EstadoNoPermiteAccion 409 `sin_rescision_mutua_pendiente`, `propuesta_propia`, `propuesta_vencida` o `estado_no_permite_rescindir`
     */
    public function responder(int $usuarioId, int $solicitudId, bool $aceptar): SolicitudServicio
    {
        $codigo = null;

        $resultado = DB::transaction(function () use ($usuarioId, $solicitudId, $aceptar, &$codigo): ?array {
            /** @var SolicitudServicio|null $solicitud */
            $solicitud = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

            if ($solicitud === null) {
                throw SolicitudInvalida::solicitudAjena();
            }

            $parte = $this->partes->de($solicitud, $usuarioId);

            /** @var RescisionMutua|null $propuesta */
            $propuesta = RescisionMutua::query()->where('solicitud_id', $solicitud->id)->where('estado', 'pendiente')->lockForUpdate()->latest('id')->first();

            if ($propuesta === null || ! $solicitud->estado->admiteRescision()) {
                $codigo = 'sin_rescision_mutua_pendiente';

                return null;
            }

            if ($propuesta->propuesta_por === $parte) {
                $codigo = 'propuesta_propia';

                return null;
            }

            if ($propuesta->vence_en->lessThanOrEqualTo(Carbon::now())) {
                $this->propuestas->transicionar($propuesta, TransicionesPropuesta::VENCIDA);
                $codigo = 'propuesta_vencida';

                return null;
            }

            $this->propuestas->transicionar($propuesta, $aceptar ? TransicionesPropuesta::ACEPTADA : TransicionesPropuesta::RECHAZADA, ['respondida_por_usuario_id' => $usuarioId, 'respondida_en' => Carbon::now()]);

            $previo = $solicitud->estado;
            $actual = $solicitud;

            if ($aceptar) {
                $actual = $this->estados->transicionar($solicitud, EstadoSolicitud::Cancelada, ActorSolicitud::from($parte), $usuarioId, $propuesta->motivo, [
                    'motivo_cancelacion' => $propuesta->motivo,
                    'cancelada_por' => ActorSolicitud::Sistema,
                    'rescindida_por' => ActorSolicitud::Mutuo,
                    'motivo_rescision' => $propuesta->motivo,
                    'rescindida_en' => Carbon::now(),
                    'rescision_causa' => 'mutuo_acuerdo',
                ]);
            }

            event(new AvisoDeCuenta('rescision_mutua_resuelta', "rescision_mutua_resuelta:{$propuesta->id}", ['solicitud' => $solicitud->id, 'resultado' => $aceptar ? 'confirmada' : 'rechazada'], $solicitud->id, [$propuesta->proponente_usuario_id]));

            return [$actual, $previo, $aceptar];
        });

        if ($resultado === null) {
            throw EstadoNoPermiteAccion::con((string) $codigo);
        }

        [$actual, $previo, $acepto] = $resultado;

        if ($acepto) {
            event(new SolicitudRescindida($actual->id, $actual->cliente_id, $actual->cliente->usuario_id, $actual->proveedor_id, $previo->value, 'mutuo', (string) $actual->motivo_rescision));
        }

        return $actual->load(['terreno', 'historial', 'reprogramacionPendiente', 'rescisionMutuaPendiente']);
    }
}
