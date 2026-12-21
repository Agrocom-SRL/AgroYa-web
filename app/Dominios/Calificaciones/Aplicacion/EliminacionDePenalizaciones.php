<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Calificaciones aporta a la eliminación de una cuenta sobre la penalización por rescindir (ADR 0052 y 0047): el `motivo` es
 * texto libre de quien rescindió, así que al ejecutarla se reemplaza por un texto neutro. La penalización se conserva (cuenta en el
 * promedio de la parte penalizada) sin nada que identifique a la persona. No impide nada ni hace nada al pedirla.
 *
 * Además (ADR 0099 §D): las penalizaciones provisionales de «Dar de baja todos mis trabajos» (causa `baja_de_la_cuenta`)
 * que todavía no se resolvieron se descartan (`exonerada`) al ejecutar la eliminación — la persona ya no conservó la
 * cuenta, así que dejan de contar; si se hubiera arrepentido, {@see ConfirmarPenalizacionesPorConservarCuenta} las habría
 * dejado firmes antes de llegar aquí.
 */
final class EliminacionDePenalizaciones implements ParticipanteDeEliminacion
{
    public function __construct(private readonly ResolverPenalizacion $resolver) {}

    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $motivo = __('seguridad.eliminacion.penalizacion_descartada_por_eliminacion');

        Penalizacion::query()
            ->where('cuenta_usuario_id', $usuarioId)
            ->where('causa', 'baja_de_la_cuenta')
            ->where('estado', 'provisional')
            ->whereDoesntHave('resolucion')
            ->get()
            ->each(fn (Penalizacion $penalizacion) => $this->resolver->ejecutar($usuarioId, $penalizacion->id, ResolverPenalizacion::EXONERADA, $motivo));

        DB::table('cal_penalizaciones')
            ->where('autor_usuario_id', $usuarioId)
            ->update(['motivo' => __('seguridad.eliminacion.motivo_borrado')]);

        // La evidencia y la apelación son texto libre de la persona (ADR 0058): se reemplazan como el motivo.
        DB::table('cal_penalizacion_evidencias')->where('autor_usuario_id', $usuarioId)->update(['texto' => __('seguridad.eliminacion.motivo_borrado')]);
        DB::table('cal_restriccion_apelaciones')->where('autor_usuario_id', $usuarioId)->update(['texto' => __('seguridad.eliminacion.motivo_borrado')]);
    }
}
