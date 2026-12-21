<?php

namespace App\Dominios\Notificaciones\Contratos;

use App\Dominios\Notificaciones\Aplicacion\PreferenciasDeAvisos;

/**
 * Lee las preferencias de avisos (notificaciones) de una cuenta
 * en la ficha del panel (ADR 0096 F6).
 */
interface LecturaPreferenciasDeAvisosDeUsuario
{
    /**
     * El catálogo de categorías de aviso del rol de la cuenta, con su estado y el interruptor
     * general — el mismo contrato que la propia cuenta ve en `GET /api/preferencias/avisos`
     * ({@see PreferenciasDeAvisos::de()}). Sin nada
     * guardado, todo activo.
     *
     * @return array{
     *   general: bool,
     *   silencio: array{activo: bool, desde: string, hasta: string, zona: string},
     *   categorias: list<array{id: string, titulo: string, descripcion: string, activo: bool, ignora_general: bool}>,
     * }
     */
    public function delUsuario(int $usuarioId, string $rol): array;
}
