<?php

namespace App\Dominios\Reclamos\Contratos;

/**
 * Lo que otros módulos necesitan saber de los reclamos de un servicio sin importar sus modelos (ADR 0003, regla 2): si hay
 * uno abierto (abre la lectura del chat por el personal y detiene la purga por retención), cuándo terminó el último y la
 * purga de su texto al vencer la retención del servicio (ADR 0047, punto 9).
 */
interface ReclamosDelServicio
{
    /** El reclamo abierto o en revisión de la solicitud, o `null`. */
    public function abiertoDe(int $solicitudId): ?int;

    /**
     * De las solicitudes dadas, las que tienen un reclamo abierto o en revisión.
     *
     * @param  list<int>  $solicitudIds
     * @return list<int>
     */
    public function conReclamoAbierto(array $solicitudIds): array;

    /**
     * Cuándo terminó el último reclamo cerrado de cada solicitud: la última modificación o el fin del plazo de apelación,
     * lo que sea posterior. Las solicitudes sin reclamo cerrado no aparecen.
     *
     * @param  list<int>  $solicitudIds
     * @return array<int, \DateTimeImmutable>
     */
    public function terminadosEn(array $solicitudIds): array;

    /**
     * Cuándo se resolvió o retiró el último reclamo cerrado de cada solicitud, sin contar el plazo de apelación.
     * Las solicitudes sin reclamo cerrado no aparecen.
     *
     * @param  list<int>  $solicitudIds
     * @return array<int, \DateTimeImmutable>
     */
    public function resueltosEn(array $solicitudIds): array;

    /** Días que tiene una parte, desde que el servicio terminó, para abrir un reclamo (el mayor de los dos plazos). */
    public function plazoDeAperturaDias(): int;

    /**
     * Solicitudes cuyos reclamos todavía conservan texto escrito por las partes.
     *
     * @return list<int>
     */
    public function conTextoSinPurgar(): array;

    /** Borra el texto de las partes en los reclamos de la solicitud (detalle y mensajes). Devuelve cuántos textos borró. */
    public function purgarTexto(int $solicitudId): int;
}
