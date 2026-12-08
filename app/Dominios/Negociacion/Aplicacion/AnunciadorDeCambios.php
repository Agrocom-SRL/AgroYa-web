<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Contratos\AnunciarCambioDeSolicitud;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;

/** Resuelve las dos partes del servicio y emite el estado de pantalla por {@see Avisador}. */
final class AnunciadorDeCambios implements AnunciarCambioDeSolicitud
{
    public function __construct(
        private readonly PasosDeSolicitud $solicitudes,
        private readonly Participantes $participantes,
        private readonly Avisador $avisador,
    ) {}

    public function anunciarALasPartes(string $tipo, int $solicitudId): void
    {
        $solicitud = $this->solicitudes->datos($solicitudId);

        if ($solicitud === null) {
            return;
        }

        $usuarios = [$solicitud->clienteUsuarioId, ...$this->participantes->cuentasDelProveedor($solicitud)];

        $this->avisador->sincronizar($tipo, $solicitudId, array_values(array_unique($usuarios)));
    }
}
