<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Frontera de Seguridad hacia la bandeja «Cambios de datos» del módulo Verificación (ADR 0088, ADR 0096): la cola, la ficha y
 * la resolución de las solicitudes de cambio de datos personales, sin que Verificación importe modelos ni casos de uso.
 * Cada solicitud es un objeto de solo lectura con `estado` (enum con `value`), `datos_propuestos`, `datos_anteriores`,
 * `usuario` y las demás columnas que muestran las vistas.
 */
interface BandejaDeCambiosDeDatos
{
    /** @return list<string> Los estados posibles de una solicitud (`pendiente`, `aprobada`, `rechazada`). */
    public function estados(): array;

    /**
     * Las pendientes primero; un estado desconocido o `null` no filtra.
     *
     * @return LengthAwarePaginator<int, covariant object>
     */
    public function listar(?string $estado, ?string $busqueda): LengthAwarePaginator;

    public function solicitud(int $id): ?object;

    /** @throws CambioDeDatosNoResuelto */
    public function aprobar(int $solicitudId, int $adminId): void;

    /** @throws CambioDeDatosNoResuelto */
    public function rechazar(int $solicitudId, int $adminId, string $motivo): void;
}
