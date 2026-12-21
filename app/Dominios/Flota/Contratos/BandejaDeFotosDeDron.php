<?php

namespace App\Dominios\Flota\Contratos;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Frontera de Flota hacia la bandeja «Fotos de drones» del módulo Verificación (ADR 0096, F2b; ADR 0091): las fotos de todos
 * los drones con su dueño, las que esperan revisión primero, y su aprobación o rechazo, sin que Verificación importe modelos
 * ni casos de uso de Flota.
 */
interface BandejaDeFotosDeDron
{
    /** @return list<string> Los estados de una foto (`en_revision`, `aprobada`, `rechazada`). */
    public function estados(): array;

    /**
     * Las fotos en revisión primero y, dentro de cada estado, la más vieja antes. Un estado desconocido o `null` no filtra; la
     * búsqueda va por marca y modelo del dron.
     *
     * @return LengthAwarePaginator<int, FotoEnBandeja>
     */
    public function listar(?string $estado, ?string $busqueda): LengthAwarePaginator;

    /**
     * Aprueba o rechaza una foto; el rechazo lleva motivo.
     *
     * @throws FotoDeDronNoRevisada si falta el motivo o la foto ya no existe.
     */
    public function revisar(int $revisorUsuarioId, int $fotoId, bool $aprobar, ?string $motivo): void;
}
