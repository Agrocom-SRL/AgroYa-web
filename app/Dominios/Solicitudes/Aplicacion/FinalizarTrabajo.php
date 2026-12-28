<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\MontoDelServicio;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizada;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El operador marca «Trabajo terminado» (`POST /solicitudes/{id}/finalizar`, ADR 0102): `adjudicada` o
 * `en_ejecucion` pasa a `finalizada`, sin exigir que se haya marcado «Trabajo iniciado». Lo pide el proveedor
 * adjudicado, titular u operador, con la misma regla de partes que la rescisión ({@see PartesDelServicio}).
 * El servidor congela el monto con decimal exacto: `monto_final` = hectáreas solicitadas por el precio
 * acordado; `hectareas_ejecutadas` queda igual a las solicitadas y `porcentaje_avance` en 100, para que el
 * monto siga siendo hectáreas ejecutadas por precio acordado. Abre el plazo de calificación (`finalizada_en`).
 * Quien no es parte ve la solicitud como inexistente (404, invariante 5 de CLAUDE.md).
 *
 * Obsoleto: el cliente de la solicitud todavía puede pedirlo, solo por las apps 1.0.2 ya instaladas; el
 * criterio para retirarlo está en el ADR 0102.
 */
final class FinalizarTrabajo
{
    public function __construct(
        private readonly MaquinaEstadosSolicitud $estados,
        private readonly PartesDelServicio $partes,
    ) {}

    /**
     * @throws SolicitudInvalida `solicitudAjena` (404)
     * @throws EstadoNoPermiteAccion 409 si ya no está `adjudicada` ni `en_ejecucion`
     */
    public function ejecutar(int $usuarioId, int $solicitudId): SolicitudServicio
    {
        [$finalizada, $parte, $clienteUsuarioId] = DB::transaction(function () use ($usuarioId, $solicitudId): array {
            /** @var SolicitudServicio|null $actual */
            $actual = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

            if ($actual === null) {
                throw SolicitudInvalida::solicitudAjena();
            }

            $parte = $this->partes->de($actual, $usuarioId);

            return [$this->cerrar($actual, ActorSolicitud::from($parte), $usuarioId), $parte, $actual->cliente->usuario_id];
        });

        event(new SolicitudFinalizada($finalizada->id, $clienteUsuarioId, $finalizada->proveedor_id, (string) $finalizada->monto_final, $parte));

        return $finalizada->load(['terreno', 'contacto', 'historial']);
    }

    /**
     * El cierre en sí, sobre la fila ya bloqueada y sin mirar quién lo pide: quien llama resolvió antes el alcance del
     * actor. Queda aparte para que el administrador pueda finalizar desde el panel (ADR 0102, punto 8).
     *
     * @throws EstadoNoPermiteAccion
     */
    private function cerrar(SolicitudServicio $actual, ActorSolicitud $actor, int $usuarioId): SolicitudServicio
    {
        if (! in_array($actual->estado, [EstadoSolicitud::Adjudicada, EstadoSolicitud::EnEjecucion], true) || $actual->precio_ha_acordado === null) {
            throw EstadoNoPermiteAccion::finalizar();
        }

        $hectareas = (string) $actual->hectareas_solicitadas;

        return $this->estados->transicionar($actual, EstadoSolicitud::Finalizada, $actor, $usuarioId, null, [
            'hectareas_ejecutadas' => $hectareas,
            'porcentaje_avance' => MontoDelServicio::porcentaje($hectareas, $hectareas),
            'monto_final' => MontoDelServicio::monto($hectareas, (string) $actual->precio_ha_acordado),
            'finalizada_en' => Carbon::now(),
        ]);
    }
}
