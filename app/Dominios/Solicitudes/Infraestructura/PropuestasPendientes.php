<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;

/** Cómo viajan las propuestas que esperan respuesta de la otra parte (ADR 0058). Nunca llevan datos de contacto. */
final class PropuestasPendientes
{
    /** @return array{id: int, propuesta_por: string, inicio_desde: string, inicio_hasta: string, motivo: ?string, vence_en: string}|null */
    public static function reprogramacion(SolicitudServicio $solicitud): ?array
    {
        $propuesta = $solicitud->reprogramacionPendiente;

        if ($propuesta === null || $propuesta->vence_en->isPast()) {
            return null;
        }

        return [
            'id' => $propuesta->id,
            'propuesta_por' => $propuesta->propuesta_por,
            'inicio_desde' => $propuesta->inicio_desde->toDateString(),
            'inicio_hasta' => $propuesta->inicio_hasta->toDateString(),
            'motivo' => $propuesta->motivo,
            'vence_en' => $propuesta->vence_en->toIso8601String(),
        ];
    }

    /** @return array{id: int, propuesta_por: string, motivo: string, vence_en: string}|null */
    public static function rescisionMutua(SolicitudServicio $solicitud): ?array
    {
        $propuesta = $solicitud->rescisionMutuaPendiente;

        if ($propuesta === null || $propuesta->vence_en->isPast()) {
            return null;
        }

        return ['id' => $propuesta->id, 'propuesta_por' => $propuesta->propuesta_por, 'motivo' => $propuesta->motivo, 'vence_en' => $propuesta->vence_en->toIso8601String()];
    }
}
