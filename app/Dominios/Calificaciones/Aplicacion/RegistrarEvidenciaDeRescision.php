<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\PenalizacionEvidencia;
use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Compartido\Dominio\TextoLibre;
use Illuminate\Support\Carbon;

/**
 * Quien rescindió por fuerza mayor o por incumplimiento de la contraparte sube evidencia (texto) por la solicitud rescindida dentro de las 72 h
 * siguientes (ADR 0057, punto 5). Solo quien rescindió, solo en su penalización provisional y sin resolver; la evidencia
 * la ve solo el administrador y es un registro nuevo de quien la sube (no se edita). Avisa al panel.
 */
final class RegistrarEvidenciaDeRescision
{
    public const int TEXTO_MIN = 10;

    public const int TEXTO_MAX = 2000;

    /** @throws CalificacionInvalida */
    public function ejecutar(int $usuarioId, int $solicitudId, string $texto): PenalizacionEvidencia
    {
        $texto = TextoLibre::sanear($texto);

        if ($texto === null || mb_strlen($texto) < self::TEXTO_MIN || mb_strlen($texto) > self::TEXTO_MAX) {
            throw CalificacionInvalida::motivoRequerido();
        }

        // Quien no rescindió ve la penalización como inexistente (invariante 5).
        $penalizacion = Penalizacion::query()->where('solicitud_id', $solicitudId)->where('autor_usuario_id', $usuarioId)->where('origen', 'rescision')->first()
            ?? throw CalificacionInvalida::penalizacionInexistente();

        if ($penalizacion->estado !== 'provisional' || $penalizacion->resolucion()->exists()) {
            throw CalificacionInvalida::penalizacionYaResuelta();
        }

        if ($penalizacion->evidencia_hasta !== null && $penalizacion->evidencia_hasta->lessThan(Carbon::now())) {
            throw CalificacionInvalida::plazoDeEvidenciaVencido();
        }

        $evidencia = PenalizacionEvidencia::query()->create(['penalizacion_id' => $penalizacion->id, 'autor_usuario_id' => $usuarioId, 'texto' => $texto]);

        event(new AvisoDeCuenta('evidencia_recibida', "evidencia_recibida:{$evidencia->id}", ['solicitud' => $penalizacion->solicitud_id], $penalizacion->solicitud_id, [], true));

        return $evidencia;
    }
}
