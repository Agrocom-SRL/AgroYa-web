<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;

/**
 * Lee las sesiones (tokens de dispositivo) de un usuario — vivas y revocadas —
 * para mostrarlas en la ficha de Clientes u Operadores en el panel.
 * El cierre de una sesión queda auditado (invariante 9).
 */
interface LecturaSesionesDeUsuario
{
    /**
     * Sesiones vivas de un usuario, ordenadas por creación descendente.
     * Cada sesión trae: id, nombre_dispositivo, created_at, last_used_at, expires_at.
     *
     * @return list<array{
     *   id: int,
     *   nombre_dispositivo: ?string,
     *   created_at: Carbon,
     *   last_used_at: ?Carbon,
     *   expires_at: ?Carbon,
     * }>
     */
    public function vivasDelUsuario(int $usuarioId): array;

    /**
     * Sesiones revocadas de un usuario, ordenadas por revocación descendente.
     * Cada sesión trae: id, nombre_dispositivo, created_at, deleted_at, deleted_by.
     *
     * @return list<array{
     *   id: int,
     *   nombre_dispositivo: ?string,
     *   created_at: Carbon,
     *   deleted_at: Carbon,
     *   deleted_by: ?int,
     * }>
     */
    public function revocadasDelUsuario(int $usuarioId): array;

    /**
     * Revoca una sesión (borrado lógico auditado). Solo para el panel. Exige que el token sea de
     * `$usuarioId`: un token ajeno pasado por la URL no se revoca (invariante 5 de CLAUDE.md).
     * Revocar una sesión ya revocada no es un error: no hace nada (dos personas del panel pueden
     * pulsar el mismo botón).
     *
     * @throws ModelNotFoundException si el token no existe o no es de ese usuario.
     */
    public function revocar(int $tokenId, int $usuarioId, int $autorId): void;
}
