<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;

/**
 * `POST /solicitudes/{id}/cancelar-proveedor` ya no devuelve la solicitud al mercado (ADR 0052): con la
 * solicitud `adjudicada` o `en_ejecucion` responde 409 `usar_rescindir` y el proveedor usa
 * `POST /solicitudes/{id}/rescindir`, que penaliza; en cualquier otro estado responde 409
 * `estado_invalido` (antes de adjudicar el proveedor retira su oferta). El motivo es obligatorio y
 * quien no es del equipo adjudicado recibe 404 (invariante 5 de CLAUDE.md).
 */
final class CancelarComoProveedor
{
    public function __construct(private readonly Participantes $participantes) {}

    /** @throws NegociacionInvalida */
    public function ejecutar(int $usuarioId, int $solicitudId, string $motivo): void
    {
        if (trim($motivo) === '') {
            throw NegociacionInvalida::dato('motivo_requerido', 'motivo');
        }

        $solicitud = $this->participantes->delEquipo($usuarioId, $solicitudId, true);

        throw NegociacionInvalida::conflicto(in_array($solicitud->estado, ['adjudicada', 'en_ejecucion'], true) ? 'usar_rescindir' : 'estado_invalido');
    }
}
