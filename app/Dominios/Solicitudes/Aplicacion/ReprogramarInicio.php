<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosReprogramacion;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\TransicionesPropuesta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Reprogramacion;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reprogramar el inicio (ADR 0058, punto 2): cualquiera de las partes propone un rango nuevo (mover o alargar) y la otra lo
 * acepta o lo rechaza en 48 h. Aceptado, el rango de la solicitud cambia SIN penalización; rechazado o vencido sigue el
 * vigente. Es la salida del clima: el inicio en el campo depende de las lluvias, no de una fecha. Solo con el trabajo
 * adjudicado y sin iniciar; una propuesta a la vez. Un trabajo sin rango (solicitud sin fecha deseada) se fija así.
 */
final class ReprogramarInicio
{
    public const int MOTIVO_MAX = 500;

    public function __construct(
        private readonly PartesDelServicio $partes,
        private readonly MaquinaEstadosReprogramacion $estados,
    ) {}

    /**
     * @throws SolicitudInvalida `solicitudAjena` (404); `rangoDeInicioInvalido` (422)
     * @throws EstadoNoPermiteAccion 409 `estado_no_permite_reprogramar` o `reprogramacion_pendiente`
     */
    public function proponer(int $usuarioId, int $solicitudId, string $inicioDesde, string $inicioHasta, ?string $motivo): SolicitudServicio
    {
        $zona = (string) config('penalizaciones.zona_horaria', 'America/La_Paz');
        $desde = Carbon::parse($inicioDesde, $zona)->startOfDay();
        $hasta = Carbon::parse($inicioHasta, $zona)->startOfDay();

        if ($hasta->lessThan($desde) || $hasta->lessThan(Carbon::now($zona)->startOfDay())) {
            throw SolicitudInvalida::rangoDeInicioInvalido();
        }

        $motivo = TextoLibre::sanear($motivo);

        if ($motivo !== null && mb_strlen($motivo) > self::MOTIVO_MAX) {
            throw SolicitudInvalida::rangoDeInicioInvalido();
        }

        DB::transaction(function () use ($usuarioId, $solicitudId, $desde, $hasta, $motivo): void {
            /** @var SolicitudServicio|null $solicitud */
            $solicitud = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

            if ($solicitud === null) {
                throw SolicitudInvalida::solicitudAjena();
            }

            $parte = $this->partes->de($solicitud, $usuarioId);

            if ($solicitud->estado !== EstadoSolicitud::Adjudicada) {
                throw EstadoNoPermiteAccion::con('estado_no_permite_reprogramar');
            }

            $this->vencerLasVencidas($solicitud->id);

            if (Reprogramacion::query()->where('solicitud_id', $solicitud->id)->where('estado', 'pendiente')->exists()) {
                throw EstadoNoPermiteAccion::con('reprogramacion_pendiente');
            }

            $propuesta = $this->estados->crear([
                'solicitud_id' => $solicitud->id,
                'propuesta_por' => $parte,
                'proponente_usuario_id' => $usuarioId,
                'inicio_desde' => $desde->toDateString(),
                'inicio_hasta' => $hasta->toDateString(),
                'motivo' => $motivo,
                'vence_en' => Carbon::now()->addHours((int) config('penalizaciones.reprogramacion_horas', 48)),
            ]);

            event(new AvisoDeCuenta('reprogramacion_propuesta', "reprogramacion_propuesta:{$propuesta->id}", [
                'solicitud' => $solicitud->id,
                'desde' => $desde->format('d/m/Y'),
                'hasta' => $hasta->format('d/m/Y'),
            ], $solicitud->id, $this->partes->usuariosDeLaContraparte($solicitud, $parte)));
        });

        return $this->cargar($solicitudId);
    }

    /**
     * La otra parte acepta (`true`) o rechaza (`false`) la propuesta pendiente.
     *
     * @throws SolicitudInvalida `solicitudAjena` (404)
     * @throws EstadoNoPermiteAccion 409 `sin_reprogramacion_pendiente`, `propuesta_propia` o `propuesta_vencida`
     */
    public function responder(int $usuarioId, int $solicitudId, bool $aceptar): SolicitudServicio
    {
        $codigo = null;

        $propuesta = DB::transaction(function () use ($usuarioId, $solicitudId, $aceptar, &$codigo): ?Reprogramacion {
            /** @var SolicitudServicio|null $solicitud */
            $solicitud = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

            if ($solicitud === null) {
                throw SolicitudInvalida::solicitudAjena();
            }

            $parte = $this->partes->de($solicitud, $usuarioId);

            /** @var Reprogramacion|null $propuesta */
            $propuesta = Reprogramacion::query()->where('solicitud_id', $solicitud->id)->where('estado', 'pendiente')->lockForUpdate()->latest('id')->first();

            if ($propuesta === null || $solicitud->estado !== EstadoSolicitud::Adjudicada) {
                $codigo = 'sin_reprogramacion_pendiente';

                return null;
            }

            if ($propuesta->propuesta_por === $parte) {
                $codigo = 'propuesta_propia';

                return null;
            }

            if ($propuesta->vence_en->lessThanOrEqualTo(Carbon::now())) {
                $this->estados->transicionar($propuesta, TransicionesPropuesta::VENCIDA);
                $codigo = 'propuesta_vencida';

                return null;
            }

            $this->estados->transicionar($propuesta, $aceptar ? TransicionesPropuesta::ACEPTADA : TransicionesPropuesta::RECHAZADA, [
                'respondida_por_usuario_id' => $usuarioId,
                'respondida_en' => Carbon::now(),
            ]);

            if ($aceptar) {
                $solicitud->forceFill(['inicio_desde' => $propuesta->inicio_desde, 'inicio_hasta' => $propuesta->inicio_hasta, 'inicio_vencido_avisado_en' => null])->save();
            }

            event(new AvisoDeCuenta('reprogramacion_resuelta', "reprogramacion_resuelta:{$propuesta->id}", [
                'solicitud' => $solicitud->id,
                'resultado' => $aceptar ? 'aceptada' : 'rechazada',
                'desde' => ($aceptar ? $propuesta->inicio_desde : $solicitud->inicio_desde)?->format('d/m/Y') ?? '—',
                'hasta' => ($aceptar ? $propuesta->inicio_hasta : $solicitud->inicio_hasta)?->format('d/m/Y') ?? '—',
            ], $solicitud->id, [$propuesta->proponente_usuario_id]));

            return $propuesta;
        });

        if ($propuesta === null) {
            throw EstadoNoPermiteAccion::con((string) $codigo);
        }

        return $this->cargar($solicitudId);
    }

    private function cargar(int $solicitudId): SolicitudServicio
    {
        return SolicitudServicio::query()->with(['terreno', 'historial', 'reprogramacionPendiente', 'rescisionMutuaPendiente'])->findOrFail($solicitudId);
    }

    /** Las propuestas cuyo plazo pasó dejan de esperar: así una nueva puede hacerse sin esperar al reloj. */
    private function vencerLasVencidas(int $solicitudId): void
    {
        $this->estados->vencerPendientes($solicitudId, soloConPlazoCumplido: true);
    }
}
