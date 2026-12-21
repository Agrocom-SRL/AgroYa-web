<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RegistrarEventoDeBitacora;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Seguridad\Contratos\LecturaSesionesDeUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Implementación de {@see LecturaSesionesDeUsuario}: lee sesiones vivas y revocadas
 * de un usuario para el panel. Solo lee `sec_tokens_dispositivo`, la tabla propia de
 * Seguridad — la plataforma del dispositivo es de Notificaciones y no se expone acá
 * (ADR 0003, regla 2: un módulo no lee tablas ajenas, ni siquiera con `DB::table`).
 */
final class ObtenerSesionesDeUsuario implements LecturaSesionesDeUsuario
{
    public function __construct(
        private readonly RevocarTokenDispositivo $revocarToken,
        private readonly RegistrarEventoDeBitacora $bitacora,
    ) {}

    public function vivasDelUsuario(int $usuarioId): array
    {
        return SecTokenDispositivo::query()
            ->where('usuario_id', $usuarioId)
            ->orderByDesc('created_at')
            ->get(['id', 'nombre_dispositivo', 'created_at', 'last_used_at', 'expires_at'])
            ->map(static fn (SecTokenDispositivo $token): array => [
                'id' => $token->id,
                'nombre_dispositivo' => $token->nombre_dispositivo,
                'created_at' => $token->created_at,
                'last_used_at' => $token->last_used_at,
                'expires_at' => $token->expires_at,
            ])
            ->all();
    }

    public function revocadasDelUsuario(int $usuarioId): array
    {
        return SecTokenDispositivo::onlyTrashed()
            ->where('usuario_id', $usuarioId)
            ->orderByDesc('deleted_at')
            ->get(['id', 'nombre_dispositivo', 'created_at', 'deleted_at', 'updated_by'])
            ->map(static fn (SecTokenDispositivo $token): array => [
                'id' => $token->id,
                'nombre_dispositivo' => $token->nombre_dispositivo,
                'created_at' => $token->created_at,
                'deleted_at' => $token->deleted_at,
                'deleted_by' => $token->updated_by,
            ])
            ->all();
    }

    /**
     * Revoca con el mismo caso de uso que usa la propia app al cerrar sesión ({@see RevocarTokenDispositivo}), con dos
     * diferencias que sí son del panel: exige que el token sea de `$usuarioId` (un token ajeno pasado por la URL
     * responde 404, nunca se revoca) y deja un evento en la bitácora (invariante 9 de CLAUDE.md) — `sec_tokens_dispositivo`
     * no lleva el observer automático porque cada inicio de sesión de campo escribiría una fila, y esta sí es una
     * acción puntual del panel sobre la cuenta de otra persona que vale la pena dejar registrada aparte.
     */
    public function revocar(int $tokenId, int $usuarioId, int $autorId): void
    {
        $token = SecTokenDispositivo::withTrashed()
            ->where('id', $tokenId)
            ->where('usuario_id', $usuarioId)
            ->first();

        if ($token === null) {
            throw (new ModelNotFoundException)->setModel(SecTokenDispositivo::class, [$tokenId]);
        }

        $yaRevocado = $token->trashed();
        // Alcanza con el id: RevocarTokenDispositivo::ejecutar() solo lo usa para `updated_by`.
        // Volver a la base por una fila que el caller (el guard `interno`) ya autenticó sería ruido.
        $actor = (new SecUser)->forceFill(['id' => $autorId]);

        $this->revocarToken->ejecutar($token, $actor);

        if (! $yaRevocado) {
            $this->bitacora->ejecutar($autorId, $token->getTable(), $token->id, AccionBitacora::Eliminado, [
                'usuario_id' => $usuarioId,
            ]);
        }
    }
}
