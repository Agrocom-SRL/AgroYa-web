<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\LecturaEliminacionDeUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecEliminacion;

/**
 * Implementación de {@see LecturaEliminacionDeUsuario}.
 */
final class ObtenerEliminacionDeUsuario implements LecturaEliminacionDeUsuario
{
    /**
     * @return array{estado: string, solicitada_en: \Illuminate\Support\Carbon, ejecutar_desde: \Illuminate\Support\Carbon, ejecutada_en: \Illuminate\Support\Carbon|null, cancelada_en: \Illuminate\Support\Carbon|null}|null
     */
    public function delUsuario(int $usuarioId): ?array
    {
        $eliminacion = SecEliminacion::query()
            ->where('usuario_id', $usuarioId)
            ->whereIn('estado', ['solicitada', 'postpuesta', 'programada'])
            ->first(['estado', 'solicitada_en', 'ejecutar_desde', 'ejecutada_en', 'cancelada_en']);

        if ($eliminacion === null) {
            return null;
        }

        return [
            'estado' => $eliminacion->estado->value,
            'solicitada_en' => $eliminacion->solicitada_en,
            'ejecutar_desde' => $eliminacion->ejecutar_desde,
            'ejecutada_en' => $eliminacion->ejecutada_en,
            'cancelada_en' => $eliminacion->cancelada_en,
        ];
    }
}
