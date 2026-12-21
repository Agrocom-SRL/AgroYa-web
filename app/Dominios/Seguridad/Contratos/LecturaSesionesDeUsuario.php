<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Lee las sesiones (tokens de dispositivo) de un usuario — vivas y revocadas —
 * para mostrarlas en la ficha de Clientes u Operadores en el panel.
 * El cierre de una sesión queda auditado (invariante 9).
 */
interface LecturaSesionesDeUsuario
{
    /**
     * Sesiones vivas de un usuario, ordenadas por creación descendente.
     * Cada sesión trae: id, nombre_dispositivo, plataforma (si existe ntf_dispositivos),
     * created_at, last_used_at, expires_at.
     *
     * @return list<array{
     *   id: int,
     *   nombre_dispositivo: ?string,
     *   plataforma: ?string,
     *   created_at: \Illuminate\Support\Carbon,
     *   last_used_at: ?\Illuminate\Support\Carbon,
     *   expires_at: ?\Illuminate\Support\Carbon,
     * }>
     */
    public function vivasDelUsuario(int $usuarioId): array;

    /**
     * Sesiones revocadas de un usuario, ordenadas por revocación descendente.
     * Cada sesión trae: id, nombre_dispositivo, plataforma (si existe), created_at, deleted_at, deleted_by.
     *
     * @return list<array{
     *   id: int,
     *   nombre_dispositivo: ?string,
     *   plataforma: ?string,
     *   created_at: \Illuminate\Support\Carbon,
     *   deleted_at: \Illuminate\Support\Carbon,
     *   deleted_by: ?int,
     * }>
     */
    public function revocadasDelUsuario(int $usuarioId): array;

    /**
     * Revoca una sesión (borrado lógico auditado). Solo para el panel.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException si no existe.
     * @throws \InvalidArgumentException si el token ya está revocado.
     */
    public function revocar(int $tokenId, int $autorId): void;
}
