<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Contratos\LecturaPreferenciasDelOperador;
use Illuminate\Support\Facades\DB;

/**
 * Implementación de {@see LecturaPreferenciasDelOperador}.
 */
final class ObtenerPreferenciasDelOperador implements LecturaPreferenciasDelOperador
{
    /**
     * @return array{nuevas_solicitudes: bool, hectareas_minimas: string|null, filtros: array<string, mixed>|null}
     */
    public function delUsuario(int $usuarioId): array
    {
        $preferencias = DB::table('neg_preferencias')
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
            'nuevas_solicitudes' => (bool) $preferencias->nuevas_solicitudes,
            'hectareas_minimas' => $preferencias->hectareas_minimas ? (string) $preferencias->hectareas_minimas : null,
            'filtros' => $preferencias->filtros,
        ];
    }
}
