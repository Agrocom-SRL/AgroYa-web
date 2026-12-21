<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Contratos\LecturaPreferenciasDelOperador;
use App\Dominios\Negociacion\Infraestructura\Eloquent\NegPreferencias;

/**
 * Implementación de {@see LecturaPreferenciasDelOperador}.
 */
final class ObtenerPreferenciasDelOperador implements LecturaPreferenciasDelOperador
{
    public function delUsuario(int $usuarioId): array
    {
        $preferencias = NegPreferencias::query()
            ->where('usuario_id', $usuarioId)
            ->first(['nuevas_solicitudes', 'hectareas_minimas', 'filtros']);

        if ($preferencias === null) {
            return [
                'nuevas_solicitudes' => true,
                'hectareas_minimas' => null,
                'filtros' => null,
            ];
        }

        return [
            'nuevas_solicitudes' => $preferencias->nuevas_solicitudes,
            'hectareas_minimas' => $preferencias->hectareas_minimas ? (string) $preferencias->hectareas_minimas : null,
            'filtros' => $preferencias->filtros,
        ];
    }
}
