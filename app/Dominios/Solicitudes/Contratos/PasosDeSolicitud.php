<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Los pasos de la solicitud que decide la negociación (invariante 7 de CLAUDE.md:
 * cada uno pasa por `MaquinaEstadosSolicitud`, con origen y autor en el historial).
 * La negociación bloquea primero la fila de la solicitud (`bloquear`) y después
 * las de sus ofertas, siempre en ese orden.
 */
interface PasosDeSolicitud
{
    /** Lectura de la solicitud; con `$bloquear` toma el bloqueo de la fila dentro de la transacción en curso. */
    public function datos(int $solicitudId, bool $bloquear = false): ?DatosSolicitudNegociable;

    /** `abierta` pasa a `con_ofertas`. No hace nada si ya lo está. */
    public function marcarConOfertas(int $solicitudId): void;

    /** `con_ofertas` vuelve a `abierta` (no queda ninguna oferta vigente). No hace nada en otro estado. */
    public function reabrirSinOfertas(int $solicitudId): void;

    /**
     * `abierta` o `con_ofertas` pasa a `adjudicada`: fija proveedor, equipo, oferta y precio acordado, y congela el monto estimado.
     *
     * @throws SolicitudNoNegociable
     */
    public function adjudicar(int $solicitudId, int $proveedorId, int $equipoId, int $ofertaId, string $precioHaAcordado, string $origen, ?int $actorUsuarioId): void;

    /**
     * Los trabajos en marcha (`adjudicada` o `en_ejecucion`) de estos equipos, con su inicio acordado (`Y-m-d`, o `null` sin fecha).
     *
     * @param  list<int>  $equipoIds
     * @return list<array{solicitud_id: int, inicio: string|null}>
     */
    public function trabajosEnMarcha(array $equipoIds): array;
}
