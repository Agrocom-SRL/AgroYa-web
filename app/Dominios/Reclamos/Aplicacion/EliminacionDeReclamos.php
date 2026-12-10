<?php

namespace App\Dominios\Reclamos\Aplicacion;

use App\Dominios\Reclamos\Dominio\EstadoReclamo;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Reclamos aporta a la eliminación de una cuenta (ADR 0047, puntos 3 y 6): un reclamo abierto o en revisión, como
 * quien lo abrió o como cliente, la impide hasta que se resuelva. Al ejecutarla se borra el texto que escribió la persona
 * (el detalle de los reclamos que abrió y sus mensajes); el reclamo, su motivo, el monto y la resolución se conservan como
 * registro del resultado, hasta la purga del texto de la contraparte a los 12 meses del cierre del servicio (punto 9).
 */
final class EliminacionDeReclamos implements ParticipanteDeEliminacion
{
    public function impedimentos(int $usuarioId): array
    {
        $abierto = DB::table('rcl_reclamos')
            ->whereNull('deleted_at')
            ->whereIn('estado', [EstadoReclamo::Abierta->value, EstadoReclamo::EnRevision->value])
            ->where(static function ($consulta) use ($usuarioId): void {
                $consulta->where('abierta_por_usuario_id', $usuarioId)->orWhere('cliente_usuario_id', $usuarioId);
            })
            ->exists();

        return $abierto ? ['reclamo_abierto'] : [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $borrado = __('seguridad.eliminacion.mensaje_borrado');

        // Por consulta directa y sin tocar `updated_at`: la fecha de cierre del reclamo cuenta para la retención del servicio.
        DB::table('rcl_reclamos')->where('abierta_por_usuario_id', $usuarioId)->update(['detalle' => $borrado]);
        DB::table('rcl_mensajes')->where('autor_usuario_id', $usuarioId)->update(['texto' => $borrado]);
    }
}
