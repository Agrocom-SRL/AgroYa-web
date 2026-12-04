<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Calificaciones aporta a la eliminación de una cuenta sobre la penalización por rescindir (ADR 0052 y 0047): el `motivo` es
 * texto libre de quien rescindió, así que al ejecutarla se reemplaza por un texto neutro. La penalización se conserva (cuenta en el
 * promedio de la parte penalizada) sin nada que identifique a la persona. No impide nada ni hace nada al pedirla.
 */
final class EliminacionDePenalizaciones implements ParticipanteDeEliminacion
{
    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        DB::table('cal_penalizaciones')
            ->where('autor_usuario_id', $usuarioId)
            ->update(['motivo' => __('seguridad.eliminacion.motivo_borrado')]);
    }
}
