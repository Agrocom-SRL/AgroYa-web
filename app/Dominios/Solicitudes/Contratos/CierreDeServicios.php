<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Cuándo se cerró un servicio, para la retención de lo que dejó (ADR 0047, punto 9) sin importar los modelos de
 * Solicitudes (ADR 0003, regla 2). Un servicio está cerrado si terminó (`finalizada` o `calificada`) o se canceló
 * (`cancelada`, también por rescisión); los demás estados no aparecen. La fecha es la última de: el último cambio de estado,
 * `finalizada_en` y `rescindida_en`: así cuenta también la vuelta de un reclamo resuelto.
 */
interface CierreDeServicios
{
    /**
     * @param  list<int>  $solicitudIds
     * @return array<int, \DateTimeImmutable> solicitud => fecha de cierre, solo las cerradas.
     */
    public function cerradosEn(array $solicitudIds): array;
}
