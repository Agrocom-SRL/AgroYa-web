<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\DispositivoPush;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\Notificacion;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\PreferenciaDeAvisos;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;

/**
 * Lo que Notificaciones aporta a la eliminación de una cuenta (ADR 0047, punto 6): al pedirla se borran los tokens de push y, al
 * ejecutarla, también los avisos de la cuenta. El borrado es físico (el lógico dejaría el dato): va por la consulta base, porque el
 * modelo de dominio no admite `forceDelete` (ADR 0007). No impide nada.
 */
final class EliminacionDeNotificaciones implements ParticipanteDeEliminacion
{
    public function __construct(private readonly RedactarBitacora $bitacora) {}

    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void
    {
        DispositivoPush::withTrashed()->where('usuario_id', $usuarioId)->toBase()->delete();
    }

    public function anonimizar(int $usuarioId): void
    {
        DispositivoPush::withTrashed()->where('usuario_id', $usuarioId)->toBase()->delete();
        // La bitácora copió los parámetros de cada aviso: el de un mensaje de la oficina puede nombrar a la persona.
        $avisos = Notificacion::withTrashed()->deUsuario($usuarioId)->toBase()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $this->bitacora->registros('ntf_notificaciones', $avisos, ['parametros']);
        Notificacion::withTrashed()->deUsuario($usuarioId)->toBase()->delete();
        PreferenciaDeAvisos::withTrashed()->where('usuario_id', $usuarioId)->toBase()->delete();
    }
}
