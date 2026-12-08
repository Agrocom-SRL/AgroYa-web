<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;

/**
 * `GET /solicitudes/{id}/rescision/consecuencia` (ADR 0057, punto 8): la consecuencia exacta de rescindir ahora, por cada
 * causa, antes de confirmar. Solo lee: no registra nada. La calcula el servidor y la app la muestra tal cual.
 */
final class ConsultarConsecuenciaDeRescision
{
    public const array CAUSAS = ['propia', 'fuerza_mayor', 'incumplimiento_contraparte'];

    public function __construct(
        private readonly PartesDelServicio $partes,
        private readonly PenalizacionesPorRescision $penalizaciones,
    ) {}

    /**
     * @return array{parte: string, inicio_desde: ?string, inicio_hasta: ?string, trabajo_iniciado: bool, consecuencias: array<string, array<string, mixed>>}
     *
     * @throws SolicitudInvalida `solicitudAjena` (404)
     * @throws EstadoNoPermiteAccion 409 si ya no está `adjudicada` ni `en_ejecucion`
     */
    public function ejecutar(int $usuarioId, int $solicitudId): array
    {
        $solicitud = SolicitudServicio::query()->with('cliente')->find($solicitudId) ?? throw SolicitudInvalida::solicitudAjena();
        $parte = $this->partes->de($solicitud, $usuarioId);

        if (! $solicitud->estado->admiteRescision()) {
            throw EstadoNoPermiteAccion::rescindir();
        }

        $datos = $this->partes->datosDeRescision($solicitud, $parte, $usuarioId);
        $consecuencias = [];

        foreach (self::CAUSAS as $causa) {
            $consecuencias[$causa] = $this->penalizaciones->consecuencia($datos, $causa)->aArreglo();
        }

        return [
            'parte' => $parte,
            'inicio_desde' => $solicitud->inicio_desde?->toDateString(),
            'inicio_hasta' => $solicitud->inicio_hasta?->toDateString(),
            'trabajo_iniciado' => $solicitud->iniciada_en !== null,
            'consecuencias' => $consecuencias,
        ];
    }
}
