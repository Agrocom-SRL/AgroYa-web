<?php

namespace App\Dominios\Calificaciones\Contratos;

/**
 * La penalización de quien rescinde un servicio adjudicado o en ejecución (ADR 0052),
 * para los módulos que deciden la rescisión. Es un registro propio de la parte penalizada,
 * aparte de las calificaciones: cuenta como una calificación de 1 estrella en su promedio y
 * nunca escribe sobre lo que la contraparte califique.
 */
interface PenalizacionesPorRescision
{
    public const string CLIENTE = 'cliente';

    public const string PROVEEDOR = 'proveedor';

    /**
     * Registra la penalización de `$parte` (`cliente` o `proveedor`) por rescindir la solicitud y
     * recalcula su promedio. Idempotente por solicitud y parte: repetirla no suma otra.
     *
     * @return bool `true` si se registró ahora; `false` si ya existía.
     */
    public function penalizar(int $solicitudId, string $parte, int $clienteId, ?int $proveedorId, int $autorUsuarioId, string $motivo): bool;

    /** Cuántas rescisiones suman al proveedor. */
    public function rescisionesDelProveedor(int $proveedorId): int;

    /**
     * Ids de las solicitudes que el proveedor rescindió desde `$desde` (para su tasa de cancelación).
     *
     * @return list<int>
     */
    public function solicitudesRescindidasPorProveedor(int $proveedorId, \DateTimeInterface $desde): array;

    /** Cuántas rescisiones suman al cliente. */
    public function rescisionesDelCliente(int $clienteId): int;
}
