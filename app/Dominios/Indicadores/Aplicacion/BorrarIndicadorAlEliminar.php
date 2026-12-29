<?php

namespace App\Dominios\Indicadores\Aplicacion;

use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/** Al anonimizar una cuenta se borra su indicador (ADR 0111). No impide eliminar ni deshace nada al pedirlo. */
final class BorrarIndicadorAlEliminar implements ParticipanteDeEliminacion
{
    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        // El texto de los mensajes es de la persona; queda quién hizo qué y cuándo.
        DB::table('ind_acciones')->where('usuario_id', $usuarioId)->update(['texto' => null]);
        rescue(fn (): int => DB::table('ind_posiciones')->where('usuario_id', $usuarioId)->delete());
    }
}
