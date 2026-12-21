<?php

namespace App\Dominios\Notificaciones\Contratos;

/**
 * Lee las preferencias de avisos (notificaciones) de un usuario
 * en la ficha del panel (ADR 0096 F6).
 */
interface LecturaPreferenciasDeAvisosDeUsuario
{
    /**
     * Preferencias de avisos del usuario: qué categorías de notificaciones
     * tiene silenciadas. Si la fila no existe, devuelve array vacío (todas activas).
     *
     * @return array<string, bool> clave => silenciado (true = silenciado, false = activo)
     */
    public function delUsuario(int $usuarioId): array;
}
