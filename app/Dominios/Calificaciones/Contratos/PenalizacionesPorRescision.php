<?php

namespace App\Dominios\Calificaciones\Contratos;

/**
 * La penalización de quien rescinde un servicio adjudicado o en ejecución (ADR 0052 y 0058), para los módulos que
 * deciden la rescisión. Es un registro propio de la parte penalizada, aparte de las calificaciones: suma estrellas de 1
 * a su promedio según el tramo y puntos de reincidencia, y nunca escribe sobre lo que la contraparte califique.
 */
interface PenalizacionesPorRescision
{
    public const string CLIENTE = 'cliente';

    public const string PROVEEDOR = 'proveedor';

    /** La consecuencia de rescindir ahora con esa causa (`propia`, `fuerza_mayor` o `incumplimiento_contraparte`). Solo lee. */
    public function consecuencia(DatosDeRescision $datos, string $causa): ConsecuenciaDeRescision;

    /**
     * Registra la penalización de `$datos->parte`, recalcula su promedio y evalúa la reincidencia. Idempotente por solicitud
     * y parte. Se llama dentro de la transacción de la rescisión.
     *
     * @return ConsecuenciaDeRescision|null la consecuencia aplicada, o `null` si ya existía.
     */
    public function penalizar(DatosDeRescision $datos, string $causa, int $autorUsuarioId, string $motivo): ?ConsecuenciaDeRescision;

    /** Cuántas rescisiones (no exoneradas) suman al proveedor. */
    public function rescisionesDelProveedor(int $proveedorId): int;

    /**
     * Ids de las solicitudes que el proveedor rescindió desde `$desde` (no exoneradas), para su tasa de cancelación.
     *
     * @return list<int>
     */
    public function solicitudesRescindidasPorProveedor(int $proveedorId, \DateTimeInterface $desde): array;

    /** Cuántas rescisiones (no exoneradas) suman al cliente. */
    public function rescisionesDelCliente(int $clienteId): int;
}
