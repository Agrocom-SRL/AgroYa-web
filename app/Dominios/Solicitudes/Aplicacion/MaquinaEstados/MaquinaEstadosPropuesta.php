<?php

namespace App\Dominios\Solicitudes\Aplicacion\MaquinaEstados;

use App\Dominios\Solicitudes\Dominio\Excepciones\PropuestaNoPermitida;
use App\Dominios\Solicitudes\Dominio\TransicionesPropuesta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Reprogramacion;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\RescisionMutua;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Base de las máquinas de las propuestas entre las partes (reprogramación y rescisión de mutuo acuerdo): consulta
 * {@see TransicionesPropuesta} antes de escribir el `estado`. Cada subclase fija el modelo que gobierna. Quien la llama ya
 * bloqueó la fila de la solicitud, así que dos respuestas a la misma propuesta no se cruzan.
 *
 * @template TModelo of Reprogramacion|RescisionMutua
 */
abstract class MaquinaEstadosPropuesta
{
    /** @return class-string<TModelo> */
    abstract protected function modelo(): string;

    /**
     * Crea la propuesta `pendiente`.
     *
     * @param  array<string, mixed>  $atributos  sin `estado`: lo fija esta clase.
     * @return TModelo
     */
    public function crear(array $atributos): Reprogramacion|RescisionMutua
    {
        $clase = $this->modelo();
        $propuesta = new $clase($atributos);
        $propuesta->estado = TransicionesPropuesta::PENDIENTE;
        $propuesta->save();

        return $propuesta;
    }

    /**
     * @param  TModelo  $propuesta
     * @param  array<string, mixed>  $cambios  atributos que se fijan junto con el estado (quién respondió y cuándo).
     * @return TModelo
     *
     * @throws PropuestaNoPermitida si la tabla no admite el paso.
     */
    public function transicionar(Reprogramacion|RescisionMutua $propuesta, string $hacia, array $cambios = []): Reprogramacion|RescisionMutua
    {
        $desde = (string) $propuesta->estado;

        if (! TransicionesPropuesta::permitida($desde, $hacia)) {
            throw PropuestaNoPermitida::entre($desde, $hacia);
        }

        $propuesta->forceFill(['estado' => $hacia] + $cambios)->save();

        return $propuesta;
    }

    /**
     * Deja `vencida` cada propuesta `pendiente` de la solicitud (todas, o solo las cuyo plazo ya pasó). Una por una, para
     * que cada paso consulte la tabla y quede en la bitácora.
     *
     * @return int cuántas venció.
     */
    public function vencerPendientes(int $solicitudId, bool $soloConPlazoCumplido = false): int
    {
        /** @var Builder<TModelo> $consulta */
        $consulta = $this->modelo()::query()->where('solicitud_id', $solicitudId)->where('estado', TransicionesPropuesta::PENDIENTE);

        if ($soloConPlazoCumplido) {
            $consulta->where('vence_en', '<=', Carbon::now());
        }

        $vencidas = 0;

        foreach ($consulta->get() as $propuesta) {
            $this->transicionar($propuesta, TransicionesPropuesta::VENCIDA);
            $vencidas++;
        }

        return $vencidas;
    }
}
