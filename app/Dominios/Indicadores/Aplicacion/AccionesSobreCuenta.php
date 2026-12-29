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

/** Las decisiones manuales sobre una cuenta (ADR 0116). Ninguna ocurre sola, salvo levantar una suspensión con fecha. */
final class AccionesSobreCuenta
{
    /** Impide vetar: hay alguien esperando ese trabajo. */
    private const TRABAJO = 'servicio_en_curso';

    public const INACTIVAS = ['poco_uso', 'uso_escaso', 'sin_actividad'];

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
            $this->estadoDe($sujeto->tipo)->suspender($this->idDeFicha($sujeto), $motivo, $actor);
            $this->cerrarProgramadas($sujeto->usuarioId);
            $this->anotar($sujeto, 'suspender', $actor, $motivo, ['hasta' => $hasta]);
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
            if (in_array(self::TRABAJO, $this->eliminacion->impedimentos($sujeto->usuarioId), true)) {
                throw new AccionRechazada(__('indicadores.rechazo.trabajo_en_marcha'));
            }
        }

        DB::transaction(function () use ($sujetos, $motivo, $actor): void {
            foreach ($sujetos as $sujeto) {
                if ($this->vetos->vigente($sujeto->usuarioId) !== null) {
                    continue;
                }
                $suspendio = $this->estadoDe($sujeto->tipo)->suspender($this->idDeFicha($sujeto), $motivo, $actor);
                $this->vetos->vetar($sujeto->usuarioId, $motivo, $actor);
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
            if ($veto?->getAttribute('suspendio')) {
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
    public function impedimentosParaEliminar(SujetoDelIndicador $sujeto, string $nivel): array
    {
        $motivos = $this->eliminacion->impedimentos($sujeto->usuarioId);
        if (! in_array($nivel, self::INACTIVAS, true)) {
            $motivos[] = 'no_esta_inactiva';
        }
        if (in_array('provisional', array_column($this->historial->penalizaciones($sujeto), 'estado'), true)) {
            $motivos[] = 'penalizacion_por_decidir';
        }

        return $motivos;
    }

    public function eliminar(SujetoDelIndicador $sujeto, string $nivel, string $motivo, int $actor): void
    {
        $this->exigirAjena($sujeto->usuarioId, $actor);
        $motivos = $this->impedimentosParaEliminar($sujeto, $nivel);
        if ($motivos !== []) {
            throw new AccionRechazada(implode(' ', array_map(fn (string $m): string => __('indicadores.rechazo.'.$m), $motivos)));
        }
        DB::transaction(function () use ($sujeto, $motivo, $actor): void {
            $this->anotar($sujeto, 'eliminar', $actor, $motivo);
            $this->eliminacion->eliminar($sujeto->usuarioId);
        });
    }

    /** `$clave` viene del formulario: reenviarlo no manda el mensaje dos veces. */
    public function escribir(SujetoDelIndicador $sujeto, string $texto, string $clave, int $actor): void
    {
        $this->exigirAjena($sujeto->usuarioId, $actor);
        DB::transaction(function () use ($sujeto, $texto, $clave, $actor): void {
            if (Accion::query()->where('clave', $clave)->lockForUpdate()->exists()) {
                return;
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
                    $this->estadoDe((string) $accion->getAttribute('sujeto_tipo'))->reactivar((int) $accion->getAttribute('sujeto_id'), null);
                    $accion->fill(['cumplida_en' => now()])->save();
                    $hechas++;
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
