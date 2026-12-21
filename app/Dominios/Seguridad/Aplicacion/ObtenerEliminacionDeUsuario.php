<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\LecturaEliminacionDeUsuario;
use App\Dominios\Seguridad\Dominio\EstadoDeEliminacion;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecEliminacion;
use Illuminate\Support\Carbon;

/**
 * Implementación de {@see LecturaEliminacionDeUsuario}.
 */
final class ObtenerEliminacionDeUsuario implements LecturaEliminacionDeUsuario
{
    /**
     * @return array{estado: string, solicitada_en: Carbon, ejecutar_desde: Carbon, ejecutada_en: Carbon|null, cancelada_en: Carbon|null}|null
     */
    public function delUsuario(int $usuarioId): ?array
    {
        // Vigente: `solicitada` o `pospuesta` ({@see EstadoDeEliminacion::vigente()}); `cancelada` y
        // `ejecutada` son terminales y no se muestran como solicitud activa.
        $vigentes = array_map(
            static fn (EstadoDeEliminacion $estado): string => $estado->value,
            array_values(array_filter(EstadoDeEliminacion::cases(), static fn (EstadoDeEliminacion $estado): bool => $estado->vigente())),
        );

        $eliminacion = SecEliminacion::query()
            ->where('usuario_id', $usuarioId)
            ->whereIn('estado', $vigentes)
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
