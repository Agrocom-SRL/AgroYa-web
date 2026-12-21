<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\LecturaSesionesDeUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use Illuminate\Support\Facades\DB;

/**
 * Implementación de {@see LecturaSesionesDeUsuario}: lee sesiones vivas y revocadas
 * de un usuario para el panel.
 */
final class ObtenerSesionesDeUsuario implements LecturaSesionesDeUsuario
{
    public function vivasDelUsuario(int $usuarioId): array
    {
        $tokens = SecTokenDispositivo::query()
            ->where('usuario_id', $usuarioId)
            ->orderByDesc('created_at')
            ->get(['id', 'nombre_dispositivo', 'created_at', 'last_used_at', 'expires_at']);

        // Obtener plataformas de ntf_dispositivos si existen
        $dispositivos = DB::table('ntf_dispositivos')
            ->where('usuario_id', $usuarioId)
            ->whereNull('deleted_at')
            ->pluck('plataforma', 'id')
            ->all();

        return $tokens->map(fn (SecTokenDispositivo $token) => [
            'id' => $token->id,
            'nombre_dispositivo' => $token->nombre_dispositivo,
            'plataforma' => $dispositivos[$token->id] ?? null,
            'created_at' => $token->created_at,
            'last_used_at' => $token->last_used_at,
            'expires_at' => $token->expires_at,
        ])->all();
    }

    public function revocadasDelUsuario(int $usuarioId): array
    {
        $tokens = SecTokenDispositivo::onlyTrashed()
            ->where('usuario_id', $usuarioId)
            ->orderByDesc('deleted_at')
            ->get(['id', 'nombre_dispositivo', 'created_at', 'deleted_at', 'updated_by']);

        // Obtener plataformas revocadas de ntf_dispositivos
        $dispositivos = DB::table('ntf_dispositivos')
            ->where('usuario_id', $usuarioId)
            ->whereNotNull('deleted_at')
            ->pluck('plataforma', 'id')
            ->all();

        return $tokens->map(fn (SecTokenDispositivo $token) => [
            'id' => $token->id,
            'nombre_dispositivo' => $token->nombre_dispositivo,
            'plataforma' => $dispositivos[$token->id] ?? null,
            'created_at' => $token->created_at,
            'deleted_at' => $token->deleted_at,
            'deleted_by' => $token->updated_by,
        ])->all();
    }

    public function revocar(int $tokenId, int $autorId): void
    {
        $token = SecTokenDispositivo::findOrFail($tokenId);

        if ($token->trashed()) {
            throw new \InvalidArgumentException(__('seguridad.sesion.ya_revocada'));
        }

        $token->updated_by = $autorId;
        $token->delete();

        // El evento `SesionDeDispositivoRevocada` se dispara automáticamente
        // en el `booted()` del modelo, registrando la bitácora.
    }
}
