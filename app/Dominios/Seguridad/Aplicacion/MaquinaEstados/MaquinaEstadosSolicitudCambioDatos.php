<?php

namespace App\Dominios\Seguridad\Aplicacion\MaquinaEstados;

use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecSolicitudCambioDatos;

/**
 * Única clase que crea y cambia el `estado` de una solicitud de cambio de datos personales (invariante 7 de CLAUDE.md,
 * ADR 0088), con su tabla de transiciones en {@see EstadoDeSolicitudDeCambio::siguientes()}. Nace `pendiente`; solo la
 * pendiente se resuelve, una vez (`409 solicitud_resuelta`). El estado nunca llega de un formulario.
 */
final class MaquinaEstadosSolicitudCambioDatos
{
    /** @param  array<string, mixed>  $atributos  sin `estado`: lo fija esta clase. */
    public function solicitar(array $atributos): SecSolicitudCambioDatos
    {
        return SecSolicitudCambioDatos::query()->create([...$atributos, 'estado' => EstadoDeSolicitudDeCambio::Pendiente]);
    }

    /**
     * Guarda que el caso de uso consulta antes de aplicar nada (con la fila ya bloqueada).
     *
     * @throws CambioDeDatosRechazado
     */
    public function exigir(SecSolicitudCambioDatos $solicitud, EstadoDeSolicitudDeCambio $destino): void
    {
        if (! $solicitud->estado->puedePasarA($destino)) {
            throw CambioDeDatosRechazado::de('solicitud_resuelta', 409);
        }
    }

    /** @throws CambioDeDatosRechazado */
    public function aprobar(SecSolicitudCambioDatos $solicitud, int $adminId): SecSolicitudCambioDatos
    {
        return $this->resolver($solicitud, EstadoDeSolicitudDeCambio::Aprobada, $adminId, null);
    }

    /** @throws CambioDeDatosRechazado */
    public function rechazar(SecSolicitudCambioDatos $solicitud, int $adminId, string $motivo): SecSolicitudCambioDatos
    {
        return $this->resolver($solicitud, EstadoDeSolicitudDeCambio::Rechazada, $adminId, $motivo);
    }

    /** @throws CambioDeDatosRechazado */
    private function resolver(SecSolicitudCambioDatos $solicitud, EstadoDeSolicitudDeCambio $destino, int $adminId, ?string $motivo): SecSolicitudCambioDatos
    {
        $this->exigir($solicitud, $destino);

        $solicitud->forceFill([
            'estado' => $destino,
            'motivo_rechazo' => $motivo,
            'resuelta_por' => $adminId,
            'resuelta_en' => now(),
            'updated_by' => $adminId,
        ])->save();

        return $solicitud;
    }
}
