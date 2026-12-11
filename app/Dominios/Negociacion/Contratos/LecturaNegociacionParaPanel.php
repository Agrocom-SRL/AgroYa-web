<?php

namespace App\Dominios\Negociacion\Contratos;

/**
 * Lectura de solo lectura de todo lo que ocurre alrededor de una solicitud, para la ficha del panel: las negociaciones de
 * cada proveedor con sus rondas y, aparte, el chat. Contrato que consume `Solicitudes` sin conocer las tablas de la
 * negociación.
 *
 * El chat no viaja con la ficha: se lee con {@see self::leerChat()}, que solo lo entrega si hay un reclamo abierto o un
 * ticket de soporte sin cerrar sobre ese servicio y deja cada lectura en la bitácora (ADR 0047, enmienda del 2026-12-09).
 */
interface LecturaNegociacionParaPanel
{
    /**
     * @return array{
     *     negociaciones: list<array{
     *         proveedor_id: int,
     *         proveedor: string,
     *         vigente: bool,
     *         ofertas: list<array{numero: int, autor: string, tipo: string, precio_ha: string, monto_estimado: string, estado: string, es_definitiva: bool, nota: ?string, motivo: ?string, vence_en: \DateTimeInterface, respondida_en: ?\DateTimeInterface}>
     *     }>
     * }
     */
    public function deLaSolicitud(int $solicitudId): array;

    /**
     * Lo que hoy abre el chat de la solicitud al personal, o `null` si nada lo abre. No lee ni registra nada.
     *
     * @return array{motivo: 'reclamo'|'soporte', id: int}|null
     */
    public function accesoAlChat(int $solicitudId): ?array;

    /**
     * El chat de la solicitud, si algo lo abre; registra la lectura en la bitácora. `null` si nada lo abre.
     *
     * @return array{motivo: 'reclamo'|'soporte', id: int, mensajes: list<array{autor_rol: string, tipo: string, texto: string, creado_en: \DateTimeInterface}>}|null
     */
    public function leerChat(int $solicitudId, int $lectorUsuarioId): ?array;
}
