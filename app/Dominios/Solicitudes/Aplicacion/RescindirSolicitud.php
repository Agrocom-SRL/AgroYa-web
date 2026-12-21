<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosReprogramacion;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosRescisionMutua;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Una de las dos partes rescinde un servicio adjudicado o en ejecución (`POST
 * /solicitudes/{id}/rescindir`, ADR 0052): el cliente dueño de la solicitud o la cuenta del
 * proveedor adjudicado (titular o operador de su equipo, el mismo alcance que cancelar como proveedor).
 * En una sola transacción con la fila bloqueada, la solicitud pasa a `cancelada` con
 * `rescindida_por`, `motivo_rescision`, `rescindida_en`, la `rescision_causa` y el `rescision_tramo`, y se registra la
 * penalización de quien rescinde en su registro propio (única por solicitud y parte), con el peso y los puntos de su tramo
 * (ADR 0058); nunca se escribe en las calificaciones de la contraparte. La negociación, al oír {@see SolicitudRescindida}, cierra la
 * oferta adjudicada y avisa a la contraparte. Quien no es parte ve la solicitud como inexistente
 * (404, invariante 5 de CLAUDE.md).
 */
final class RescindirSolicitud
{
    public const int MOTIVO_MIN = 10;

    public const int MOTIVO_MAX = 500;

    public function __construct(
        private readonly MaquinaEstadosSolicitud $estados,
        private readonly PartesDelServicio $partes,
        private readonly PenalizacionesPorRescision $penalizaciones,
        private readonly MaquinaEstadosReprogramacion $reprogramaciones,
        private readonly MaquinaEstadosRescisionMutua $rescisionesMutuas,
    ) {}

    /**
     * @param  string  $causa  `propia`, `fuerza_mayor` o `incumplimiento_contraparte` (ADR 0058).
     * @param  string|null  $versionConsecuencia  la de la vista previa; si ya no coincide, 409 `consecuencia_cambio`.
     *
     * @throws SolicitudInvalida `solicitudAjena` (404) si la cuenta no es parte; `motivoRequerido` y `causaInvalida` (422)
     * @throws EstadoNoPermiteAccion 409 si ya no está `adjudicada` ni `en_ejecucion`, o si cambió la consecuencia
     */
    public function ejecutar(int $usuarioId, int $solicitudId, string $motivo, string $causa = 'propia', ?string $versionConsecuencia = null): SolicitudServicio
    {
        if (! in_array($causa, ConsultarConsecuenciaDeRescision::CAUSAS, true)) {
            throw SolicitudInvalida::causaInvalida();
        }

        return $this->rescindir($usuarioId, $solicitudId, $motivo, $causa, $versionConsecuencia);
    }

    /**
     * La misma rescisión, pero por «Dar de baja todos mis trabajos» al pedir eliminar la cuenta (ADR 0047 y 0099 §D): la
     * causa es siempre `baja_de_la_cuenta` (nunca la declara la persona, así que no pasa por el filtro de
     * {@see ConsultarConsecuenciaDeRescision::CAUSAS}) y no hay versión de consecuencia que verificar: la vista previa de la
     * baja masiva ya la mostró sumada. Sigue siendo la misma máquina de estados y la misma transacción por solicitud.
     *
     * @throws SolicitudInvalida `solicitudAjena` (404) si la cuenta no es parte; `motivoRequerido` (422)
     * @throws EstadoNoPermiteAccion 409 si ya no está `adjudicada` ni `en_ejecucion`
     */
    public function porEliminacionDeCuenta(int $usuarioId, int $solicitudId, string $motivo): SolicitudServicio
    {
        return $this->rescindir($usuarioId, $solicitudId, $motivo, 'baja_de_la_cuenta', null);
    }

    private function rescindir(int $usuarioId, int $solicitudId, string $motivo, string $causa, ?string $versionConsecuencia): SolicitudServicio
    {
        $motivo = TextoLibre::sanear($motivo);

        if ($motivo === null || mb_strlen($motivo) < self::MOTIVO_MIN || mb_strlen($motivo) > self::MOTIVO_MAX) {
            throw SolicitudInvalida::motivoRequerido();
        }

        $resultado = DB::transaction(function () use ($usuarioId, $solicitudId, $motivo, $causa, $versionConsecuencia): array {
            /** @var SolicitudServicio|null $actual */
            $actual = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

            if ($actual === null) {
                throw SolicitudInvalida::solicitudAjena();
            }

            $parte = $this->partes->de($actual, $usuarioId);
            $previo = $actual->estado;

            if (! $previo->admiteRescision()) {
                throw EstadoNoPermiteAccion::rescindir();
            }

            $datos = $this->partes->datosDeRescision($actual, $parte, $usuarioId);
            $consecuencia = $this->penalizaciones->consecuencia($datos, $causa);

            // La transparencia (ADR 0058, punto 8): lo que la persona vio es lo que se aplica.
            if ($versionConsecuencia !== null && ! hash_equals($consecuencia->version(), $versionConsecuencia)) {
                throw EstadoNoPermiteAccion::consecuenciaCambio($consecuencia->aArreglo());
            }

            $origen = ActorSolicitud::from($parte);

            try {
                $rescindida = $this->estados->transicionar($actual, EstadoSolicitud::Cancelada, $origen, $usuarioId, $motivo, [
                    'motivo_cancelacion' => $motivo,
                    'cancelada_por' => $origen,
                    'rescindida_por' => $origen,
                    'motivo_rescision' => $motivo,
                    'rescindida_en' => Carbon::now(),
                    'rescision_causa' => $causa,
                    'rescision_tramo' => $consecuencia->tramo,
                ]);
            } catch (TransicionSolicitudNoPermitida) {
                throw EstadoNoPermiteAccion::rescindir();
            }

            $aplicada = $this->penalizaciones->penalizar($datos, $causa, $usuarioId, $motivo) ?? $consecuencia;

            // Las propuestas que esperaban respuesta ya no tienen objeto.
            $this->reprogramaciones->vencerPendientes($rescindida->id);
            $this->rescisionesMutuas->vencerPendientes($rescindida->id);

            return [$rescindida, $previo, $parte, $actual->cliente->usuario_id, $aplicada->aArreglo()];
        });

        [$rescindida, $previo, $parte, $clienteUsuarioId, $aplicada] = $resultado;

        event(new SolicitudRescindida($rescindida->id, $rescindida->cliente_id, $clienteUsuarioId, $rescindida->proveedor_id, $previo->value, $parte, $motivo));

        // Solo para la respuesta de esta llamada: la consecuencia que se aplicó a quien rescindió (no se guarda en la solicitud).
        $rescindida->setAttribute('consecuencia_aplicada', $aplicada);

        return $rescindida->load(['terreno', 'historial']);
    }
}
