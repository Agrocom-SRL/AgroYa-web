<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Lee el estado de una solicitud de eliminación de cuenta
 * en la ficha del panel (ADR 0096 F6, ADR 0047).
 */
interface LecturaEliminacionDeUsuario
{
    /**
     * Solicitud de eliminación activa (no ejecutada ni cancelada) del usuario,
     * o `null` si no hay ninguna.
     *
     * @return array{
     *   estado: string,
     *   solicitada_en: \Illuminate\Support\Carbon,
     *   ejecutar_desde: \Illuminate\Support\Carbon,
     *   ejecutada_en: ?\Illuminate\Support\Carbon,
     *   cancelada_en: ?\Illuminate\Support\Carbon,
     * }|null
     */
    public function delUsuario(int $usuarioId): ?array;
}
