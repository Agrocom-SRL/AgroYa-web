<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Support\Carbon;

/**
 * Lee los términos y políticas aceptados por un usuario en la ficha
 * del panel (ADR 0096 F6).
 */
interface LecturaAceptacionesDeUsuario
{
    /**
     * Aceptaciones activas del usuario (términos y políticas),
     * una fila por documento + versión, ordenadas por documento.
     *
     * @return list<array{
     *   documento: string,
     *   version: string,
     *   aceptado_en: Carbon,
     *   app: string,
     * }>
     */
    public function delUsuario(int $usuarioId): array;
}
