<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/** Al eliminar la cuenta se borran sus contactos de referencia: son datos de terceros (ADR 0047 y 0109). */
final class EliminacionDeContactosDeReferencia implements ParticipanteDeEliminacion
{
    public function __construct(private readonly RedactarBitacora $bitacora) {}

    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $ids = DB::table('sec_contactos_referencia')->where('usuario_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        DB::table('sec_contactos_referencia')->whereIn('id', $ids)->delete();
        $this->bitacora->registros('sec_contactos_referencia', $ids);
    }
}
