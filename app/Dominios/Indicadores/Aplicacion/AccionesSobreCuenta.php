<?php

namespace App\Dominios\Indicadores\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\MensajeDelAdministradorEnviado;
use App\Dominios\Indicadores\Contratos\CambioDeEstadoDeCuenta;
use App\Dominios\Indicadores\Contratos\HistorialDeCuenta;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Indicadores\Dominio\AccionRechazada;
use App\Dominios\Indicadores\Infraestructura\Eloquent\Accion;
use App\Dominios\Seguridad\Contratos\EliminacionPorAdministrador;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Las decisiones manuales sobre una cuenta (ADR 0116). Ninguna ocurre sola, salvo levantar una suspensión con fecha. */
final class AccionesSobreCuenta
{
    /** Impide vetar: hay alguien esperando ese trabajo. */
    private const MENSAJES_POR_HORA = 5;

    private const TRABAJO = 'servicio_en_curso';

    public const FALTA_PLAZO = 'falta_plazo';

    /** @param  iterable<CambioDeEstadoDeCuenta>  $estados */
    public function __construct(
        private readonly iterable $estados,
        private readonly VetosDeCuentas $vetos,
        private readonly EliminacionPorAdministrador $eliminacion,
        private readonly HistorialDeCuenta $historial,
        private readonly Indicadores $indicadores,
    ) {}

    public function suspender(SujetoDelIndicador $sujeto, string $motivo, ?Carbon $hasta, int $actor): void
    {
        $this->exigirAjena($sujeto->usuarioId, $actor);
        DB::transaction(function () use ($sujeto, $motivo, $hasta, $actor): void {
            $estado = $this->estadoDe($sujeto->tipo);
            $estado->suspender($this->idDeFicha($sujeto), $motivo, $actor);
            $this->cerrarProgramadas($sujeto->usuarioId);
            $this->anotar($sujeto, 'suspender', $actor, $motivo, ['hasta' => $hasta, 'marca' => $estado->marca($this->idDeFicha($sujeto))]);
        });
        $this->indicadores->refrescar($sujeto->usuarioId);
    }

    /**
     * Vetar exige resolver antes los trabajos en marcha: se comprueban todas las cuentas antes de tocar ninguna.
     *
     * @param  list<SujetoDelIndicador>  $sujetos  la cuenta y, si se pidió, la de la otra app.
     */
    public function vetar(array $sujetos, string $motivo, int $actor): void
    {
        foreach ($sujetos as $sujeto) {
            $this->exigirAjena($sujeto->usuarioId, $actor);
        }

        // En orden de cuenta, como quien bloquea las dos partes de un trato.
        usort($sujetos, fn (SujetoDelIndicador $a, SujetoDelIndicador $b): int => $a->usuarioId <=> $b->usuarioId);

        DB::transaction(function () use ($sujetos, $motivo, $actor): void {
            foreach ($sujetos as $sujeto) {
                $this->eliminacion->bloquear($sujeto->usuarioId);
                if (in_array(self::TRABAJO, $this->eliminacion->impedimentos($sujeto->usuarioId), true)) {
                    throw new AccionRechazada(__('indicadores.rechazo.trabajo_en_marcha'));
                }
            }
            foreach ($sujetos as $sujeto) {
                if ($this->vetos->vigente($sujeto->usuarioId) !== null) {
                    continue;
                }
                $suspendio = $this->estadoDe($sujeto->tipo)->suspender($this->idDeFicha($sujeto), $motivo, $actor);
                $this->vetos->vetar($sujeto->usuarioId, $motivo, $actor);
                // Un veto anula la reactivación que estuviera programada.
                $this->cerrarProgramadas($sujeto->usuarioId);
                $this->anotar($sujeto, 'vetar', $actor, $motivo, ['suspendio' => $suspendio]);
            }
        });

        foreach ($sujetos as $sujeto) {
            $this->indicadores->refrescar($sujeto->usuarioId);
        }
    }

    /** La cuenta vuelve a como estaba antes del veto: si ya estaba suspendida, sigue suspendida. Vale también para una eliminada. */
    public function quitarVeto(int $usuarioId, string $motivo, int $actor): void
    {
        $this->exigirAjena($usuarioId, $actor);
        if ($this->vetos->vigente($usuarioId) === null) {
            return;
        }
        $veto = $this->accionDeVeto($usuarioId);
        DB::transaction(function () use ($usuarioId, $motivo, $actor, $veto): void {
            $this->vetos->quitar($usuarioId, $motivo, $actor);
            DB::table('ind_posiciones')->where('usuario_id', $usuarioId)->update(['vetado_en' => null]);
            if ($veto?->getAttribute('suspendio') && ! $this->eliminacion->eliminada($usuarioId)) {
                $this->estadoDe((string) $veto->getAttribute('sujeto_tipo'))->reactivar((int) $veto->getAttribute('sujeto_id'), $actor);
            }
            $this->anotarSobre($veto, $usuarioId, 'quitar_veto', $actor, $motivo);
        });
        $this->indicadores->refrescar($usuarioId);
    }

    public function renovarVeto(int $usuarioId, string $motivo, int $actor): void
    {
        $this->exigirAjena($usuarioId, $actor);
        if ($this->vetos->vigente($usuarioId) === null) {
            return;
        }
        $this->vetos->renovar($usuarioId, $motivo, $actor);
        $this->anotarSobre($this->accionDeVeto($usuarioId), $usuarioId, 'renovar_veto', $actor, $motivo);
    }

    private function accionDeVeto(int $usuarioId): ?Accion
    {
        return Accion::query()->where('usuario_id', $usuarioId)->where('accion', 'vetar')->orderByDesc('id')->first();
    }

    private function anotarSobre(?Accion $veto, int $usuarioId, string $accion, int $actor, string $motivo): void
    {
        if ($veto !== null) {
            Accion::query()->create([
                'usuario_id' => $usuarioId, 'sujeto_tipo' => $veto->getAttribute('sujeto_tipo'), 'sujeto_id' => $veto->getAttribute('sujeto_id'),
                'accion' => $accion, 'actor_usuario_id' => $actor, 'motivo' => $motivo,
            ]);
        }
    }

    /** @return list<string> por qué no se puede eliminar hoy. */
    public function impedimentosParaEliminar(SujetoDelIndicador $sujeto): array
    {
        $motivos = $this->eliminacion->impedimentos($sujeto->usuarioId);
        $faltan = $this->diasParaPoderEliminar($sujeto);
        if ($faltan > 0) {
            $motivos[] = self::FALTA_PLAZO.':'.$faltan;
        }
        if (in_array('provisional', array_column($this->historial->penalizaciones($sujeto), 'estado'), true)) {
            $motivos[] = 'penalizacion_por_decidir';
        }

        return $motivos;
    }

    public function eliminar(SujetoDelIndicador $sujeto, string $motivo, int $actor): void
    {
        $this->exigirAjena($sujeto->usuarioId, $actor);
        try {
            DB::transaction(function () use ($sujeto, $motivo, $actor): void {
                $this->eliminacion->bloquear($sujeto->usuarioId);
                $motivos = $this->impedimentosParaEliminar($sujeto);
                if ($motivos !== []) {
                    throw new AccionRechazada(implode(' ', array_map(self::explicar(...), $motivos)));
                }
                $this->anotar($sujeto, 'eliminar', $actor, $motivo);
                $this->eliminacion->eliminar($sujeto->usuarioId);
            });
        } catch (AccionRechazada $rechazo) {
            throw $rechazo;
        } catch (Throwable $falla) {
            // Sin el mensaje: el de una consulta fallida trae los valores enlazados.
            Log::error('La eliminación de una cuenta desde el panel falló.', [
                'usuario_id' => $sujeto->usuarioId,
                'excepcion' => $falla::class,
                'origen' => basename($falla->getFile()).':'.$falla->getLine(),
            ]);

            throw new AccionRechazada(__('indicadores.rechazo.eliminacion_fallida'));
        }
    }

    /** Días de calendario de La Paz que faltan para el plazo sin actividad; 0 si ya se cumplió. */
    private function diasParaPoderEliminar(SujetoDelIndicador $sujeto): int
    {
        $plazo = (int) config('indicadores.dias_para_eliminar');
        $ultima = $this->indicadores->ultimaActividad($sujeto);

        if ($ultima === null) {
            return $plazo;
        }

        $dia = Carbon::instance($ultima)->setTimezone('America/La_Paz')->toDateString();
        $hoy = Carbon::now('America/La_Paz')->toDateString();

        return max(0, $plazo - (int) Carbon::parse($dia)->diffInDays(Carbon::parse($hoy)));
    }

    /** Un impedimento es `clave` o `clave:cuál`. */
    public static function explicar(string $motivo): string
    {
        [$clave, $cual] = array_pad(explode(':', $motivo, 2), 2, '');

        return __('indicadores.rechazo.'.$clave, ['cual' => $cual]);
    }

    /** `$clave` viene del formulario: reenviarlo no manda el mensaje dos veces. */
    public function escribir(SujetoDelIndicador $sujeto, string $texto, string $clave, int $actor): void
    {
        $this->exigirAjena($sujeto->usuarioId, $actor);
        DB::transaction(function () use ($sujeto, $texto, $clave, $actor): void {
            if (Accion::query()->where('clave', $clave)->lockForUpdate()->exists()) {
                return;
            }
            $this->eliminacion->bloquear($sujeto->usuarioId);
            if ($this->vetos->vigente($sujeto->usuarioId) !== null) {
                throw new AccionRechazada(__('indicadores.rechazo.cuenta_vetada'));
            }
            if (Accion::query()->where('usuario_id', $sujeto->usuarioId)->where('accion', 'escribir')->where('created_at', '>', now()->subHour())->count() >= self::MENSAJES_POR_HORA) {
                throw new AccionRechazada(__('indicadores.rechazo.tope_de_mensajes'));
            }
            $accion = $this->anotar($sujeto, 'escribir', $actor, null, ['texto' => $texto, 'clave' => $clave]);
            event(new MensajeDelAdministradorEnviado($accion->id, $sujeto->usuarioId, $texto, $sujeto->tipo, $this->idDeFicha($sujeto)));
        });
    }

    /** La tarea programada: levanta las suspensiones con fecha cumplida. Repetirla no cambia nada. */
    public function reactivarVencidas(): int
    {
        $vencidas = Accion::query()->where('accion', 'suspender')->whereNull('cumplida_en')->whereNotNull('hasta')->where('hasta', '<=', now())->get();
        $hechas = 0;

        foreach ($vencidas as $accion) {
            // Mientras haya veto la suspensión con fecha queda pendiente.
            if ($this->vetos->vigente((int) $accion->getAttribute('usuario_id')) !== null) {
                continue;
            }
            rescue(function () use ($accion, &$hechas): void {
                DB::transaction(function () use ($accion, &$hechas): void {
                    $estado = $this->estadoDe((string) $accion->getAttribute('sujeto_tipo'));
                    $id = (int) $accion->getAttribute('sujeto_id');
                    // Solo se levanta la suspensión que se programó: cualquier cambio posterior la anula.
                    if ($estado->sigueVigente($id, (string) $accion->getAttribute('marca'))) {
                        $estado->reactivar($id, null);
                        $hechas++;
                    }
                    $accion->fill(['cumplida_en' => now()])->save();
                });
                $this->indicadores->refrescar((int) $accion->getAttribute('usuario_id'));
            });
        }

        return $hechas;
    }

    private function cerrarProgramadas(int $usuarioId): void
    {
        Accion::query()->where('usuario_id', $usuarioId)->where('accion', 'suspender')->whereNull('cumplida_en')->get()
            ->each(fn (Accion $a) => $a->fill(['cumplida_en' => now()])->save());
    }

    /** Nadie actúa sobre sí mismo ni sobre una cuenta del panel. */
    private function exigirAjena(int $usuarioId, int $actor): void
    {
        if ($this->eliminacion->esPropiaODelPanel($usuarioId, $actor)) {
            throw new AccionRechazada(__('indicadores.rechazo.cuenta_propia'));
        }
    }

    private function idDeFicha(SujetoDelIndicador $sujeto): int
    {
        return (int) ($sujeto->tipo === 'cliente' ? $sujeto->clienteId : $sujeto->operadorId);
    }

    private function estadoDe(string $tipo): CambioDeEstadoDeCuenta
    {
        foreach ($this->estados as $estado) {
            if ($estado->tipo() === $tipo) {
                return $estado;
            }
        }

        throw new \LogicException("Sin cambio de estado para {$tipo}.");
    }

    /** @param  array<string, mixed>  $extra */
    private function anotar(SujetoDelIndicador $sujeto, string $accion, int $actor, ?string $motivo, array $extra = []): Accion
    {
        return Accion::query()->create([
            'usuario_id' => $sujeto->usuarioId, 'sujeto_tipo' => $sujeto->tipo, 'sujeto_id' => $this->idDeFicha($sujeto),
            'accion' => $accion, 'actor_usuario_id' => $actor, 'motivo' => $motivo, ...$extra,
        ]);
    }
}
