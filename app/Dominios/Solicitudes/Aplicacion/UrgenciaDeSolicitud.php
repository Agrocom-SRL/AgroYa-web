<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\MotivoUrgencia;
use Illuminate\Support\Carbon;

/**
 * Valida la urgencia que declara el cliente (`negociacion-contrato.md` §3.10).
 * El servidor no la deduce de la fecha deseada ni de ningún otro dato: solo
 * existe si el cliente la declara. Sin `urgente`, la fecha límite y el motivo
 * se ignoran y quedan nulos.
 */
final class UrgenciaDeSolicitud
{
    /**
     * @return array{fecha_limite: ?string, motivo_urgencia: ?MotivoUrgencia}
     *
     * @throws SolicitudInvalida
     */
    public static function validar(bool $urgente, ?string $fechaLimite, ?string $motivo, ?string $ventanaDesde, ?string $ventanaHasta): array
    {
        if (! $urgente) {
            return ['fecha_limite' => null, 'motivo_urgencia' => null];
        }

        if ($fechaLimite === null || $fechaLimite === '') {
            throw SolicitudInvalida::fechaLimiteRequerida();
        }

        $limite = Carbon::parse($fechaLimite)->startOfDay();

        if ($limite->lt(PublicarSolicitud::hoyDeNegocio())) {
            throw SolicitudInvalida::fechaLimitePasada();
        }

        $maximo = (int) config('negociacion.urgencia.dias_maximos', 14);

        if ($limite->gt(PublicarSolicitud::hoyDeNegocio()->addDays($maximo))) {
            throw SolicitudInvalida::fechaLimiteFueraDeRango($maximo);
        }

        foreach ([$ventanaDesde, $ventanaHasta] as $fecha) {
            if ($fecha !== null && Carbon::parse($fecha)->startOfDay()->gt($limite)) {
                throw SolicitudInvalida::ventanaPosteriorAFechaLimite();
            }
        }

        return [
            'fecha_limite' => $limite->toDateString(),
            'motivo_urgencia' => $motivo === null || $motivo === '' ? null : MotivoUrgencia::from($motivo),
        ];
    }
}
