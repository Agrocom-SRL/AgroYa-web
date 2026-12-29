<?php

namespace App\Dominios\Indicadores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/** Al anonimizar una cuenta se borra su indicador (ADR 0111). No impide eliminar ni deshace nada al pedirlo. */
final class BorrarIndicadorAlEliminar implements ParticipanteDeEliminacion
{
    public function __construct(private readonly RedactarBitacora $bitacora) {}

    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        // Mensajes y motivos los escribe la oficina y pueden nombrar a la persona; queda quién hizo qué y cuándo.
        $acciones = DB::table('ind_acciones')->where('usuario_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        DB::table('ind_acciones')->whereIn('id', $acciones)->update(['texto' => null, 'motivo' => null]);
        $this->bitacora->registros('ind_acciones', $acciones, ['texto', 'motivo']);
        rescue(fn (): int => DB::table('ind_posiciones')->where('usuario_id', $usuarioId)->delete());
    }
}
