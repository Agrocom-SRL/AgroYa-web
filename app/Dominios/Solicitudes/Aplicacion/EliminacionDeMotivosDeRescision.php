<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Solicitudes aporta a la eliminación de una cuenta sobre el motivo de una rescisión (ADR 0052 y 0047): quien rescindió escribió
 * un texto libre que queda copiado en la solicitud (`motivo_rescision` y `motivo_cancelacion`) y en su historial. Al ejecutarla, en las
 * solicitudes que esa cuenta rescindió, esos textos se reemplazan por uno neutro; el hecho de la rescisión, quién fue (la parte) y
 * cuándo se conservan. Sirve a clientes y a proveedores. No impide nada ni hace nada al pedirla; es idempotente.
 */
final class EliminacionDeMotivosDeRescision implements ParticipanteDeEliminacion
{
    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        // Los motivos de las propuestas de reprogramación y de rescisión de común acuerdo (ADR 0057) también son texto libre.
        DB::table('sol_reprogramaciones')->where('proponente_usuario_id', $usuarioId)->whereNotNull('motivo')->update(['motivo' => __('seguridad.eliminacion.motivo_borrado')]);
        DB::table('sol_rescisiones_mutuas')->where('proponente_usuario_id', $usuarioId)->update(['motivo' => __('seguridad.eliminacion.motivo_borrado')]);

        $solicitudes = DB::table('sol_solicitud_cambios_estado')
            ->where('actor_usuario_id', $usuarioId)
            ->where('estado_nuevo', 'cancelada')
            ->whereIn('solicitud_id', DB::table('sol_solicitudes_servicio')->whereNotNull('rescindida_por')->select('id'))
            ->pluck('solicitud_id')
            ->all();

        if ($solicitudes === []) {
            return;
        }

        $texto = __('seguridad.eliminacion.motivo_borrado');

        DB::table('sol_solicitudes_servicio')->whereIn('id', $solicitudes)->update(['motivo_rescision' => $texto, 'motivo_cancelacion' => $texto]);
        DB::table('sol_solicitud_cambios_estado')
            ->whereIn('solicitud_id', $solicitudes)
            ->where('actor_usuario_id', $usuarioId)
            ->where('estado_nuevo', 'cancelada')
            ->update(['motivo' => $texto]);
    }
}
