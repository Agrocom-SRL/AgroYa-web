<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\LecturaAceptacionesDeUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecAceptacion;

/**
 * Implementación de {@see LecturaAceptacionesDeUsuario}.
 */
final class ObtenerAceptacionesDeUsuario implements LecturaAceptacionesDeUsuario
{
    public function delUsuario(int $usuarioId): array
    {
        return SecAceptacion::query()
            ->where('usuario_id', $usuarioId)
            ->orderBy('documento')
            ->get(['documento', 'version', 'aceptado_en', 'app'])
            ->map(fn (SecAceptacion $aceptacion) => [
                'documento' => $aceptacion->documento,
                'version' => $aceptacion->version,
                'aceptado_en' => $aceptacion->aceptado_en,
                'app' => $aceptacion->app,
            ])
            ->all();
    }
}
