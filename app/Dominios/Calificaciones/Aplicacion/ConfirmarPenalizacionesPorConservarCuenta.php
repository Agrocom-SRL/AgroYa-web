<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Seguridad\Contratos\ConfirmacionDePenalizacionesPorEliminacion;

/**
 * La cuenta se arrepiente de eliminarse dentro de la gracia (ADR 0047 y 0099 §D): las penalizaciones provisionales de
 * «Dar de baja todos mis trabajos» (causa `baja_de_la_cuenta`, sin resolución todavía) quedan firmes, con la misma
 * resolución que usaría un administrador ({@see ResolverPenalizacion}), pero sin uno: la decide el destino de la cuenta.
 */
final class ConfirmarPenalizacionesPorConservarCuenta implements ConfirmacionDePenalizacionesPorEliminacion
{
    public function __construct(private readonly ResolverPenalizacion $resolver) {}

    public function confirmarPorConservarLaCuenta(int $usuarioId): void
    {
        $motivo = __('seguridad.eliminacion.penalizacion_confirmada_por_conservar');

        Penalizacion::query()
            ->where('cuenta_usuario_id', $usuarioId)
            ->where('causa', 'baja_de_la_cuenta')
            ->where('estado', 'provisional')
            ->whereDoesntHave('resolucion')
            ->get()
            ->each(function (Penalizacion $penalizacion) use ($usuarioId, $motivo): void {
                $this->resolver->ejecutar($usuarioId, $penalizacion->id, ResolverPenalizacion::CONFIRMADA, $motivo);
            });
    }
}
