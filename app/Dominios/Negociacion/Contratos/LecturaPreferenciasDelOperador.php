<?php

namespace App\Dominios\Negociacion\Contratos;

/**
 * Lee las preferencias del operador (disponibilidad, filtros de búsqueda)
 * en la ficha del panel (ADR 0096 F6).
 */
interface LecturaPreferenciasDelOperador
{
    /**
     * Preferencias del operador: si quiere recibir nuevas solicitudes,
     * hectáreas mínimas, y filtros (departamentos, códigos de cultivo, etc.).
     * Si no existe, devuelve values por defecto.
     *
     * @return array{
     *   nuevas_solicitudes: bool,
     *   hectareas_minimas: ?string,
     *   filtros: array<string, mixed>|null,
     * }
     */
    public function delUsuario(int $usuarioId): array;
}
