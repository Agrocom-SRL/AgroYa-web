<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosReprogramacion;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosRescisionMutua;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\TransicionesPropuesta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Reprogramacion;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\RescisionMutua;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lo que el reloj hace por un trabajo adjudicado (`solicitudes:vigilar-plazos`, ADR 0058): vence las propuestas de
 * reprogramación y de rescisión de común acuerdo que la otra parte no respondió en 48 h (y avisa a quien las hizo), y avisa a
 * ambas partes cuando el rango de inicio pasó sin «Trabajo iniciado». NUNCA da por iniciado un trabajo ni penaliza a nadie por
 * eso: las partes reprograman o rescinden. Idempotente.
 *
 * @return array{propuestas_vencidas: int, inicios_vencidos: int}
 */
final class VigilarPlazosDelTrabajo
{
    public function __construct(
        private readonly PartesDelServicio $partes,
        private readonly MaquinaEstadosReprogramacion $reprogramaciones,
        private readonly MaquinaEstadosRescisionMutua $rescisionesMutuas,
    ) {}

    /** @return array{propuestas_vencidas: int, inicios_vencidos: int} */
    public function ejecutar(?Carbon $ahora = null): array
    {
        $ahora ??= Carbon::now();
        $propuestas = 0;
        $inicios = 0;

        Reprogramacion::query()->where('estado', 'pendiente')->where('vence_en', '<=', $ahora)->each(function (Reprogramacion $propuesta) use (&$propuestas): void {
            $propuestas += $this->vencer($this->reprogramaciones, $propuesta, 'reprogramacion_resuelta');
        });

        RescisionMutua::query()->where('estado', 'pendiente')->where('vence_en', '<=', $ahora)->each(function (RescisionMutua $propuesta) use (&$propuestas): void {
            $propuestas += $this->vencer($this->rescisionesMutuas, $propuesta, 'rescision_mutua_resuelta');
        });

        SolicitudServicio::query()->with('cliente')
            ->where('estado', EstadoSolicitud::Adjudicada->value)
            ->whereNotNull('inicio_hasta')
            ->whereNull('iniciada_en')
            ->whereNull('inicio_vencido_avisado_en')
            ->each(function (SolicitudServicio $solicitud) use ($ahora, &$inicios): void {
                if ($this->partes->finDelRango($solicitud->inicio_hasta)?->greaterThan($ahora) ?? true) {
                    return;
                }

                try {
                    DB::transaction(function () use ($solicitud, $ahora, &$inicios): void {
                        /** @var SolicitudServicio|null $actual */
                        $actual = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitud->id);

                        if ($actual === null || $actual->estado !== EstadoSolicitud::Adjudicada || $actual->inicio_vencido_avisado_en !== null) {
                            return;
                        }

                        $actual->forceFill(['inicio_vencido_avisado_en' => $ahora])->save();
                        event(new AvisoDeCuenta('inicio_vencido', "inicio_vencido:{$actual->id}:{$actual->inicio_hasta->toDateString()}", ['solicitud' => $actual->id], $actual->id, $this->partes->usuariosDeAmbas($actual)));
                        $inicios++;
                    });
                } catch (Throwable $error) {
                    report($error);
                }
            });

        return ['propuestas_vencidas' => $propuestas, 'inicios_vencidos' => $inicios];
    }

    private function vencer(MaquinaEstadosReprogramacion|MaquinaEstadosRescisionMutua $estados, Reprogramacion|RescisionMutua $propuesta, string $tipoDeAviso): int
    {
        try {
            return (int) DB::transaction(function () use ($estados, $propuesta, $tipoDeAviso): int {
                $actual = $propuesta::query()->lockForUpdate()->find($propuesta->id);

                if ($actual === null || $actual->estado !== 'pendiente') {
                    return 0;
                }

                $estados->transicionar($actual, TransicionesPropuesta::VENCIDA);
                event(new AvisoDeCuenta($tipoDeAviso, "{$tipoDeAviso}:{$actual->id}", ['solicitud' => $actual->solicitud_id, 'resultado' => 'vencida', 'desde' => '—', 'hasta' => '—'], $actual->solicitud_id, [$actual->proponente_usuario_id]));

                return 1;
            });
        } catch (Throwable $error) {
            report($error);

            return 0;
        }
    }
}
