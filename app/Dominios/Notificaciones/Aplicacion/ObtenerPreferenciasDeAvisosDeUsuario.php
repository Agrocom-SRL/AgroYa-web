<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Notificaciones\Contratos\LecturaPreferenciasDeAvisosDeUsuario;
use Illuminate\Support\Facades\DB;

/**
 * Implementación de {@see LecturaPreferenciasDeAvisosDeUsuario}.
 */
final class ObtenerPreferenciasDeAvisosDeUsuario implements LecturaPreferenciasDeAvisosDeUsuario
{
    public function delUsuario(int $usuarioId): array
    {
        $preferencias = DB::table('ntf_preferencias_avisos')
            ->where('usuario_id', $usuarioId)
            ->first(['silencio']);

        if ($preferencias === null || $preferencias->silencio === null) {
            return [];
        }

        // silencio es un JSON array de categorías silenciadas
        $silenciadas = json_decode((string) $preferencias->silencio, true) ?? [];
        $categorias = [
            'solicitudes' => ! in_array('solicitudes', $silenciadas),
            'ofertas' => ! in_array('ofertas', $silenciadas),
            'mensajes' => ! in_array('mensajes', $silenciadas),
            'calificaciones' => ! in_array('calificaciones', $silenciadas),
            'reclamos' => ! in_array('reclamos', $silenciadas),
        ];

        return $categorias;
    }
}
