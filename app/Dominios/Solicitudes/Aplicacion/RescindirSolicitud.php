<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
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
 * `rescindida_por`, `motivo_rescision` y `rescindida_en`, y se registra la penalización de quien
 * rescinde en su registro propio (única por solicitud y parte); nunca se escribe en las
 * calificaciones de la contraparte. La negociación, al oír {@see SolicitudRescindida}, cierra la
 * oferta adjudicada y avisa a la contraparte. Quien no es parte ve la solicitud como inexistente
 * (404, invariante 5 de CLAUDE.md).
 */
final class RescindirSolicitud
{
    public const int MOTIVO_MIN = 10;

    public const int MOTIVO_MAX = 500;

    public function __construct(
        private readonly MaquinaEstadosSolicitud $estados,
        private readonly LecturaProveedores $proveedores,
        private readonly PenalizacionesPorRescision $penalizaciones,
    ) {}

    /**
     * @throws SolicitudInvalida `solicitudAjena` (404) si la cuenta no es parte; `motivoRequerido` (422)
     * @throws EstadoNoPermiteAccion 409 si ya no está `adjudicada` ni `en_ejecucion`
     */
    public function ejecutar(int $usuarioId, int $solicitudId, string $motivo): SolicitudServicio
    {
        $motivo = TextoLibre::sanear($motivo);

        if ($motivo === null || mb_strlen($motivo) < self::MOTIVO_MIN || mb_strlen($motivo) > self::MOTIVO_MAX) {
            throw SolicitudInvalida::motivoRequerido();
        }

        $resultado = DB::transaction(function () use ($usuarioId, $solicitudId, $motivo): array {
            /** @var SolicitudServicio|null $actual */
            $actual = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

            if ($actual === null) {
                throw SolicitudInvalida::solicitudAjena();
            }

            $parte = $this->parteDe($actual, $usuarioId);
            $previo = $actual->estado;

            if (! $previo->admiteRescision()) {
                throw EstadoNoPermiteAccion::rescindir();
            }

            $origen = ActorSolicitud::from($parte);

            try {
                $rescindida = $this->estados->transicionar($actual, EstadoSolicitud::Cancelada, $origen, $usuarioId, $motivo, [
                    'motivo_cancelacion' => $motivo,
                    'cancelada_por' => $origen,
                    'rescindida_por' => $origen,
                    'motivo_rescision' => $motivo,
                    'rescindida_en' => Carbon::now(),
                ]);
            } catch (TransicionSolicitudNoPermitida) {
                throw EstadoNoPermiteAccion::rescindir();
            }

            $this->penalizaciones->penalizar($rescindida->id, $parte, $rescindida->cliente_id, $rescindida->proveedor_id, $usuarioId, $motivo);

            return [$rescindida, $previo, $parte, $actual->cliente->usuario_id];
        });

        [$rescindida, $previo, $parte, $clienteUsuarioId] = $resultado;

        event(new SolicitudRescindida($rescindida->id, $rescindida->cliente_id, $clienteUsuarioId, $rescindida->proveedor_id, $previo->value, $parte, $motivo));

        return $rescindida->load(['terreno', 'historial']);
    }

    /**
     * `cliente` o `proveedor`, según de qué lado del servicio es la cuenta.
     *
     * @throws SolicitudInvalida `solicitudAjena` si no es de ninguno.
     */
    private function parteDe(SolicitudServicio $solicitud, int $usuarioId): string
    {
        if ($solicitud->cliente->usuario_id === $usuarioId) {
            return PenalizacionesPorRescision::CLIENTE;
        }

        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        if ($proveedor !== null && $solicitud->proveedor_id !== null && $solicitud->proveedor_id === $proveedor->id) {
            return PenalizacionesPorRescision::PROVEEDOR;
        }

        throw SolicitudInvalida::solicitudAjena();
    }
}
